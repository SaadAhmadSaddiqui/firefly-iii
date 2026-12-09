<?php

declare(strict_types=1);

namespace FireflyIII\Console\Commands\Tools;

use Carbon\Carbon;
use FireflyIII\Enums\AutoBudgetType;
use FireflyIII\Models\Account;
use FireflyIII\Models\AutoBudget;
use FireflyIII\Models\Bill;
use FireflyIII\Models\Budget;
use FireflyIII\Models\BudgetLimit;
use FireflyIII\Models\PiggyBank;
use FireflyIII\Models\Rule;
use FireflyIII\Models\RuleTrigger;
use FireflyIII\Models\TransactionCurrency;
use FireflyIII\Models\TransactionJournal;
use FireflyIII\Repositories\PiggyBank\PiggyBankRepositoryInterface;
use FireflyIII\Support\Models\AvailableBudgetCalculator;
use FireflyIII\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * December 2026: budget limits (Dec 1–4 actual + Dec 5–31 plan), two new savings goals,
 * and subscription clean-up after the Nov 10 – Dec 4 import.
 * See storage/budget-plans/monthly/2026-12_DECEMBER_BUDGET.md.
 */
class SetupDecemberBudget extends Command
{
    protected $description = 'Apply December 2026 budget limits, piggy banks and subscription changes.';

    protected $signature = 'firefly:setup-december-budget
                            {--user=1 : Firefly III user ID}
                            {--dry-run : Preview without saving}';

    /** @var array<int, array{name: string, amount: string}> */
    private const array DECEMBER_BUDGETS = [
        // Fixed / committed
        ['name' => 'Transfer to Dad', 'amount' => '5100'],
        // The Dec 27 Rent Fund share (linked piggy) shows as "spent" here.
        ['name' => 'Rent', 'amount' => '4834'],
        ['name' => 'Business Tools', 'amount' => '2640'],
        ['name' => 'Car Loan', 'amount' => '1265'],
        ['name' => 'Utilities (e& + SEWA)', 'amount' => '1210'],
        ['name' => 'Personal Subscriptions', 'amount' => '560'],
        ['name' => 'Fitness (GymNation, 2 people)', 'amount' => '394'],
        ['name' => 'Donations', 'amount' => '280'],
        ['name' => 'Referral Commission', 'amount' => '300'],
        // Variable (Dec 1–4 actual + Dec 5–31 allocation)
        ['name' => 'Groceries', 'amount' => '2190'],
        ['name' => 'Dining Out', 'amount' => '1140'],
        ['name' => 'Transportation', 'amount' => '1040'],
        ['name' => "Bashaair's Shopping", 'amount' => '1025'],
        ['name' => 'Food Delivery', 'amount' => '785'],
        ['name' => 'Shopping', 'amount' => '440'],
        ['name' => 'Miscellaneous / Cash', 'amount' => '350'],
        ['name' => 'Activities / Outings', 'amount' => '300'],
        ['name' => 'Family Transfer', 'amount' => '270'],
        ['name' => 'Family Usage of Credit Cards', 'amount' => '100'],
        ['name' => "Bashaair's Grooming", 'amount' => '150'],
        ['name' => 'Medical', 'amount' => '150'],
        ['name' => 'Grooming', 'amount' => '100'],
        ['name' => 'Government Services', 'amount' => '100'],
        ['name' => 'Bank Fees', 'amount' => '0'],
        ['name' => 'Travel', 'amount' => '0'],
        ['name' => 'OSAP Repayment', 'amount' => '0'],
    ];

    /**
     * New goals. `saved` is moved in now from Emirates NBD.
     *
     * @var array<int, array{name: string, target: string, target_date: null|string, saved: string, notes: string}>
     */
    private const array PIGGY_BANKS = [
        ['name' => 'Kazakhstan Trip (Mar 2027)', 'target' => '0', 'target_date' => '2027-03-01', 'saved' => '1500', 'notes' => 'Target TBD once the trip is costed. Dec 2026: 1,500 (half the Nov 9 draft; November overspend took the rest).'],
        ['name' => 'Emergency Fund', 'target' => '15000', 'target_date' => null, 'saved' => '0', 'notes' => 'One month of essentials (rent share, Dad, car loan, utilities, groceries, fuel). Fed from half of each month\'s unused buffer.'],
    ];

    /** Morning Glory's Workspace: last invoice covered Sep 1–26, 2026; last charge on our cards Aug 1. */
    private const array DEACTIVATE_SUBSCRIPTIONS = ['Google Workspace (Morningg)'];

    private bool $dryRun = false;

    private string $prefix = '';

    public function handle(): int
    {
        $this->dryRun = (bool) $this->option('dry-run');
        $this->prefix = $this->dryRun ? '[DRY RUN] ' : '';
        $user         = User::find((int) $this->option('user'));
        $currency     = TransactionCurrency::where('code', 'AED')->first();
        if (null === $user || null === $currency) {
            $this->error('User or AED currency not found.');

            return 1;
        }

        DB::beginTransaction();

        try {
            $this->info('--- DECEMBER 2026 BUDGET LIMITS ---');
            $total = '0';
            foreach (self::DECEMBER_BUDGETS as $def) {
                $this->applyBudget($user, $currency, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'), $def);
                $total = bcadd($total, $def['amount']);
            }
            $this->line(sprintf('  %sTotal of limits: AED %s', $this->prefix, $total));
            $this->recalculateAvailableBudget($user, $currency, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

            $this->newLine();
            $this->info('--- PIGGY BANKS ---');
            foreach (self::PIGGY_BANKS as $def) {
                $this->createPiggyBank($user, $def);
            }

            $this->newLine();
            $this->info('--- SUBSCRIPTIONS ---');
            foreach (self::DEACTIVATE_SUBSCRIPTIONS as $name) {
                $this->deactivateSubscription($user, $name);
            }
            $this->fixGoogleOne($user);
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());

            return 1;
        }

        if ($this->dryRun) {
            DB::rollBack();
            $this->info('Dry run complete — rolled back.');

            return 0;
        }
        DB::commit();
        $this->info('December 2026 changes applied.');

        return 0;
    }

    /** @param array{name: string, amount: string} $def */
    private function applyBudget(User $user, TransactionCurrency $currency, Carbon $start, Carbon $end, array $def): void
    {
        $budget = Budget::where('user_id', $user->id)->where('name', $def['name'])->whereNull('deleted_at')->first();
        if (null === $budget) {
            $this->warn(sprintf('  %sBudget "%s" not found — skipped.', $this->prefix, $def['name']));

            return;
        }
        if (!$budget->active) {
            $budget->active = true;
            $budget->save();
        }

        $auto = AutoBudget::where('budget_id', $budget->id)->first() ?? new AutoBudget();
        if (!$auto->exists) {
            $auto->budget()->associate($budget);
            $auto->transaction_currency_id = $currency->id;
            $auto->period                  = 'monthly';
        }
        $auto->auto_budget_type = AutoBudgetType::AUTO_BUDGET_RESET->value;
        $auto->amount           = $def['amount'];
        $auto->save();

        $limit = BudgetLimit::where('budget_id', $budget->id)->where('transaction_currency_id', $currency->id)
            ->where('start_date', $start->format('Y-m-d'))->first() ?? new BudgetLimit();
        if (!$limit->exists) {
            $limit->budget()->associate($budget);
            $limit->start_date              = $start;
            $limit->transaction_currency_id = $currency->id;
            $limit->generated               = false;
            $limit->period                  = 'monthly';
        }
        $limit->end_date = $end;
        $limit->amount   = $def['amount'];
        $limit->save();

        $this->line(sprintf('  %s%-34s AED %8s', $this->prefix, $def['name'], $def['amount']));
    }

    /** Limits saved on the model skip Firefly's form events, so the dashboard's available budget is refreshed here. */
    private function recalculateAvailableBudget(User $user, TransactionCurrency $currency, Carbon $start, Carbon $end): void
    {
        $calculator = new AvailableBudgetCalculator();
        $calculator->setUser($user);
        $calculator->setCurrency($currency);
        $calculator->setStart($start);
        $calculator->setEnd($end);
        $calculator->recalculateByRange();
        $this->line(sprintf('  %sAvailable budget recalculated for %s', $this->prefix, $start->format('F Y')));
    }

    /** @param array{name: string, target: string, target_date: null|string, saved: string, notes: string} $def */
    private function createPiggyBank(User $user, array $def): void
    {
        if (PiggyBank::where('name', $def['name'])->whereNull('deleted_at')->exists()) {
            $this->line(sprintf('  %s"%s" already exists — skipped', $this->prefix, $def['name']));

            return;
        }
        // The piggy bank factory resolves the primary currency and its repositories from the logged-in user.
        auth()->login($user);
        /** @var PiggyBankRepositoryInterface $repo */
        $repo = app(PiggyBankRepositoryInterface::class);
        $repo->setUser($user);
        $nbd  = Account::where('user_id', $user->id)->where('name', 'Emirates NBD')->whereNull('deleted_at')->firstOrFail();

        $repo->store([
            'name'                    => $def['name'],
            'target_amount'           => $def['target'],
            'start_date'              => Carbon::parse('2026-12-04', 'Asia/Dubai'),
            'target_date'             => null === $def['target_date'] ? null : Carbon::parse($def['target_date'], 'Asia/Dubai'),
            'transaction_currency_code' => 'AED',
            'accounts'                => [['account_id' => $nbd->id, 'current_amount' => $def['saved']]],
            'notes'                   => $def['notes'],
            'order'                   => 0,
        ]);
        $this->line(sprintf('  %sCreated "%s" (target %s, saved %s, Emirates NBD)', $this->prefix, $def['name'], '0' === $def['target'] ? 'TBD' : $def['target'], $def['saved']));
    }

    private function deactivateSubscription(User $user, string $name): void
    {
        $bill = Bill::where('user_id', $user->id)->where('name', $name)->whereNull('deleted_at')->first();
        if (null === $bill) {
            $this->warn(sprintf('  %sSubscription "%s" not found — skipped.', $this->prefix, $name));

            return;
        }
        $bill->active = false;
        $bill->save();
        Rule::whereNull('deleted_at')->whereHas('ruleActions', fn ($q) => $q->where('action_type', 'link_to_bill')->where('action_value', $name))->update(['active' => false]);
        $this->line(sprintf('  %sDeactivated "%s" and its rule', $this->prefix, $name));
    }

    /** Google One now posts as "GOOGLE*GOOGLE*ONE 14M", which the "GOOGLE ONE" rule misses. */
    private function fixGoogleOne(User $user): void
    {
        $bill = Bill::where('user_id', $user->id)->where('name', 'Google One Storage (Personal)')->whereNull('deleted_at')->first();
        if (null === $bill) {
            return;
        }
        $rule = Rule::whereNull('deleted_at')->whereHas('ruleActions', fn ($q) => $q->where('action_type', 'link_to_bill')->where('action_value', $bill->name))->first();
        if (null !== $rule) {
            RuleTrigger::where('rule_id', $rule->id)->where('trigger_type', 'description_contains')->update(['trigger_value' => 'GOOGLE*ONE']);
        }
        $linked = TransactionJournal::where('user_id', $user->id)->whereNull('deleted_at')->whereNull('bill_id')
            ->where('date', '>=', '2026-11-01')->where('description', 'ilike', '%GOOGLE*ONE%')
            ->whereHas('transactions', fn ($q) => $q->where('amount', '>', 7)->where('amount', '<', 8))
            ->update(['bill_id' => $bill->id]);
        $this->line(sprintf('  %sGoogle One rule now matches "GOOGLE*ONE"; linked %d charge(s)', $this->prefix, $linked));
    }
}

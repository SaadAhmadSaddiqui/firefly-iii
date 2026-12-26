@extends('layout.v3.session')
@section('content')
    <div class="row" x-data="index" data-account-resize-label="{{ __('firefly.resize_account_column') }}">
        <div class="col-12 text-end">
            <button type="button" class="btn btn-link btn-sm mb-2" data-account-reset hidden>
                {{ __('firefly.reset_account_column_widths') }}
            </button>
        </div>
        <template x-if="true === loadingPage">
            <div class="col-lg-12 text-center">
                <div id="status-box" class="p-3 install-box-border">
                    <div class="spinner-border spinner-border-sm" role="status">
                        <span class="visually-hidden">{{ __('firefly.thinking') }}</span>
                    </div>
                </div>
            </div>
        </template>
        <template x-if="false === loadingPage && 0 === count && true === active">
            <div>
                <x-empty-page :route="route('accounts.create', [$objectType])" type="accounts" :object-type="$objectType" />
            </div>
        </template>
        <template x-if="false === loadingPage && 0 !== count">
        <template x-for="(data, tableId) in groupedObjects" :key="tableId">
                <div class="col-lg-12 col-md-12 col-sm-12 data-holder mb-2">
                <div class="card accounts-card"  :data-group="tableId" data-type="{{ $objectType }}" :id="'account-index-{{ $objectType }}-' + tableId">
                    <div class="card-header">
                        <div class="row">
                            <div class="col">
                                <template x-if="'ungrouped' === data.title">
                                    <h3 class="card-title">{{ trans('firefly.default_group_title_name') }}</h3>
                                </template>
                                <template x-if="'ungrouped' !== data.title">
                                    <h3 class="card-title" x-text="data.title"></h3>
                                </template>
                            </div>
                                <div class="col text-end" role="group">
                                    <div class="btn-group" role="group">
                                    <a :href="'{{ route('accounts.create', [$objectType]) . '?_from=' . urlencode($FF3_FROM) }}&amp;object_group_id=' + data.object_group_id" class="btn btn-sm btn-outline-success">
                                        <span class="bi bi-plus-circle"></span> {{ __('firefly.make_new_'. $objectType . '_account') }}
                                    </a>
                                    </div>
                            <button type="button" class="btn btn-tool collapse-button" data-lte-toggle="card-collapse" aria-label="Collapse card">
                                <em data-lte-icon="expand" class="bi bi-plus-lg"></em>
                                <em data-lte-icon="collapse" class="bi bi-dash-lg"></em>
                            </button>
                                </div>

                        </div>
                    </div>
                    <div class="card-body p-0">
                        <x-elements.alpine.page-navigation />
                        <div class="account-table-scroll" tabindex="0" role="region" aria-label="{{ $subTitle }}">
                        <table :data-sort-identifier="tableId" class="table table-valign-middle table-sm table-hover sortable account-table">
                            <thead>
                            <tr>
                                <th data-account-column="order" data-account-resize-label="{{ __('list.drag_and_drop') }}" data-sort-column="order" data-edit-column="name">
                                    <span class="title">&nbsp;</span>
                                </th>
                                <th data-account-column="name" data-sort-column="name" data-filter-column="name"><span class="title">{{ trans('list.name') }}</span></th>
                                <template x-if="'asset' === objectType">
                                    {{-- hide on LG and smaller. --}}
                                    <th data-account-column="role" data-sort-column="role"  class="d-lg-table-cell d-none"><span class="title">{{ trans('list.role') }}</span></th>
                                </template>
                                <template x-if="'liabilities' === objectType">
                                    <th data-account-column="type" data-sort-column="account_type_id"><span class="title">{{ trans('list.liability_type') }}</span></th>
                                </template>
                                <template x-if="'liabilities' === objectType">
                                    <th  data-account-column="direction" data-sort-column="liability_direction"><span class="title">{{ trans('form.liability_direction') }}</span></th>
                                </template>
                                <template x-if="'liabilities' === objectType">
                                    <th data-account-column="interest" data-sort-column="liability_interest"><span class="title">{{ trans('list.interest') }}</span>
                                        ({{ trans('list.interest_period') }})
                                    </th>
                                </template>
                                <th  data-account-column="number" data-sort-column="account_number_and_iban" data-filter-column="account_number_and_iban"><span class="title">{{ trans('form.account_number') }}</span></th>
                                <template x-if="'liabilities' !== objectType">
                                    <th class="text-end" data-account-column="balance" data-sort-column="current_balance"><span class="title">{{ trans('list.currentBalance') }}</span></th>
                                </template>
                                <template x-if="'asset' === objectType">
                                    <th class="text-end" data-account-column="available" title="{{ trans('firefly.fork_available_balance_help') }}">{{ trans('firefly.fork_available_balance') }}</th>
                                </template>
                                <template x-if="'liabilities' === objectType">
                                    <th data-account-column="debt" data-sort-column="debt_amount">
                                        <span class="title">{{ trans('firefly.left_in_debt') }}</span>
                                    </th>
                                </template>
                                <th data-account-column="active" class="d-md-table-cell d-none">{{ trans('list.active') }}</th>
                                {{-- hide last activity to make room for other stuff --}}
                                <template x-if="'liabilities' !== objectType">
                                    {{-- hide on LG and smaller. --}}
                                    <th data-account-column="last-activity" data-sort-column="last_activity" class="d-lg-table-cell d-none"><span class="title">{{ trans('list.lastActivity') }}</span></th>
                                </template>
                                {{-- hide on SM --}}
                                <th data-account-column="difference" data-sort-column="balance_difference" class="text-end d-lg-table-cell d-none"><span class="title">{{ trans('list.balanceDiff') }}</span></th>
                                <th data-account-column="actions" data-account-resize-label="{{ __('firefly.actions') }}">&nbsp;</th>
                            </tr>
                            </thead>
                            <tbody>
                            <template x-for="account in data.items" :key="account.id">
                                <tr :data-id="account.id">
                                    <td>
                                        <template
                                            x-if="('asset' === objectType || 'liabilities' === objectType) && 'asc' === sortableTable.sortDirections[tableId] && 'order' === sortableTable.sortColumns[tableId] && groupedObjects[tableId].items.length > 1">
                                            <span class="btn btn-outline-secondary btn-sm bi bi-list object-handle"></span>
                                        </template>
                                    </td>
                                    <td>
                                        <a :href="'./accounts/show/' + account.id" :title="account.name"
                                           x-text="account.name" class="abc"></a>
                                        <template x-if="account.location">
                                            <span class="bi bi-map"></span>
                                        </template>
                                        <template x-if="account.is_payment_processor">
                                            <span class="bi bi-receipt-cutoff"></span>
                                        </template>
                                        <template x-if="true === account.has_attachments">
                                            <span class="bi bi-paperclip"></span>
                                        </template>
                                        <em data-column="name" :data-id="account.id" class="edit-button bi bi-pencil"></em>
                                        <form class="row row-cols-lg-auto g-3 align-items-center edit-form d-none">
                                            <div class="col-12">
                                                <input type="text" :data-original-value="account.name" :value="account.name" class="form-control-sm form-control" :placeholder="i18next.t('form.name')">
                                            </div>
                                            <div class="col-12">
                                                <div class="btn-group btn-group-sm">
                                                    <button :data-id="account.id" data-column="name" type="button" class="submit-data-button btn btn-sm btn-success"><em class="bi bi-check"></em></button>
                                                    <button data-column="name" :data-id="account.id" type="button" class="close-edit-button btn btn-sm btn-danger"><em class="bi bi-x"></em></button>
                                                </div>
                                            </div>
                                        </form>
                                    </td>
                                    <template x-if="'asset' === objectType">
                                        <td class="d-lg-table-cell d-none">
                                            <template x-if="null !== account.role">
                                                <span x-text="i18next.t('firefly.account_role_' + account.role)"></span>
                                            </template>
                                            <template x-if="null === account.role || '' === account.role">
                                                <span>~</span>
                                            </template>
                                        </td>
                                    </template>
                                    <template x-if="'liabilities' === objectType">
                                        <td>
                                            <span x-text="account.liability_type"></span>
                                        </td>
                                    </template>
                                    <template x-if="'liabilities' === objectType">
                                        <td>
                                            <span x-text="account.liability_direction"></span>
                                        </td>
                                    </template>
                                    <template x-if="'liabilities' === objectType">
                                        <td>
                                            <span x-text="account.liability_interest"></span>%
                                            (<span x-text="account.liability_interest_period"></span>)
                                        </td>
                                    </template>
                                    <td>
                                        <span x-text="account.iban"></span>
                                        <template x-if="'' === account.iban">
                                            <span x-text="account.account_number"></span>
                                        </template>
                                    </td>
                                    <template x-if="'liabilities' !== objectType">
                                        <td class="text-end">
                                            <template x-if="!convertToPrimary || account.primary_currency_id === account.currency_id">
                                            <span>
                                                <template x-if="0.0 === account.current_balance_float">
                                                    <span class="money-neutral" x-text="account.current_balance"></span>
                                                </template>
                                                <template x-if="account.current_balance_float > 0.0">
                                                    <span class="money-positive" x-text="account.current_balance"></span>
                                                </template>
                                                <template x-if="account.current_balance_float < 0.0">
                                                    <span class="money-negative" x-text="account.current_balance"></span>
                                                </template>
                                            </span>
                                            </template>
                                            <template x-if="convertToPrimary && account.primary_currency_id !== account.currency_id">
                                            <span>
                                                <template x-if="0.0 === account.current_balance_float">
                                                    <span>~ <span class="money-neutral" x-text="account.pc_current_balance"></span></span>
                                                </template>
                                                <template x-if="account.current_balance_float > 0.0">
                                                    <span>~ <span class="money-positive" x-text="account.pc_current_balance"></span></span>
                                                </template>
                                                <template x-if="account.current_balance_float < 0.0">
                                                    <span>~ <span class="money-negative" x-text="account.pc_current_balance"></span></span>
                                                </template>
                                                   <template x-if="0.0 === account.current_balance_float">
                                                        <span>(<span class="money-neutral" x-text="account.current_balance"></span>)</span>
                                                    </template>
                                                    <template x-if="account.current_balance_float > 0.0">
                                                        <span>(<span class="money-positive" x-text="account.current_balance"></span>)</span>
                                                    </template>
                                                    <template x-if="account.current_balance_float < 0.0">
                                                        <span>(<span class="money-negative" x-text="account.current_balance"></span>)</span>
                                                    </template>
                                            </span>
                                            </template>
                                        </td>
                                    </template>
                                    <template x-if="'asset' === objectType">
                                        <td class="text-end">
                                            <span :class="account.available.cls" x-text="account.available.text"></span>
                                            <template x-for="piggy in account.piggies" :key="piggy.id">
                                                <small class="d-block text-muted account-piggy">
                                                    <a :href="'./piggy-banks/show/' + piggy.id" x-text="piggy.name"></a>:
                                                    <span class="account-amount" x-text="piggy.amount"></span>
                                                </small>
                                            </template>
                                        </td>
                                    </template>
                                    <template x-if="'liabilities' === objectType">
                                        <td class="text-end">
                                            <template x-if="!convertToPrimary || account.primary_currency_id === account.currency_id">
                                            <span>
                                                <template x-if="0.0 === account.current_debt_float">
                                                    <span class="money-neutral" x-text="account.current_debt"></span>
                                                </template>
                                                <template x-if="account.current_debt_float > 0.0">
                                                    <span class="money-positive" x-text="account.current_debt"></span>
                                                </template>
                                                <template x-if="account.current_debt_float < 0.0">
                                                    <span class="money-negative" x-text="account.current_debt"></span>
                                                </template>
                                            </span>
                                            </template>
                                            <template x-if="convertToPrimary && account.primary_currency_id !== account.currency_id">
                                            <span>
                                                <template x-if="0.0 === account.current_debt_float">
                                                    <span>~ <span class="money-neutral" x-text="account.pc_current_debt"></span></span>
                                                </template>
                                                <template x-if="account.current_debt_float > 0.0">
                                                    <span>~ <span class="money-positive" x-text="account.pc_current_debt"></span></span>
                                                </template>
                                                <template x-if="account.current_debt_float < 0.0">
                                                    <span>~ <span class="money-negative" x-text="account.pc_current_debt"></span></span>
                                                </template>
                                                   <template x-if="0.0 === account.current_debt_float">
                                                        <span>(<span class="money-neutral" x-text="account.current_debt"></span>)</span>
                                                    </template>
                                                    <template x-if="account.current_debt_float > 0.0">
                                                        <span>(<span class="money-positive" x-text="account.current_debt"></span>)</span>
                                                    </template>
                                                    <template x-if="account.current_debt_float < 0.0">
                                                        <span>(<span class="money-negative" x-text="account.current_debt"></span>)</span>
                                                    </template>
                                            </span>
                                            </template>
                                        </td>
                                    </template>
                                    <td class="d-md-table-cell d-none">
                                        <template x-if="true === account.active">
                                            <span class="bi bi-check text-success"></span>
                                        </template>
                                        <template x-if="false === account.active">
                                            <span class="bi bi-x text-danger"></span>
                                        </template>
                                    </td>
                                    <template x-if="'liabilities' !== objectType">
                                        <td class="account-date d-lg-table-cell d-none">
                                            <template x-if="true === account.no_last_activity">
                                                <em class="text-muted" x-text="account.last_activity"></em>
                                            </template>
                                            <template x-if="false === account.no_last_activity">
                                                <span :title="account.last_activity_title" x-text="account.last_activity"></span>
                                            </template>
                                        </td>
                                    </template>
                                    <td class="text-end d-lg-table-cell d-none">
                                        <template x-if="!convertToPrimary || account.primary_currency_id === account.currency_id">
                                            <span>
                                                <template x-if="0.0 === account.balance_difference_float">
                                                    <span class="money-neutral" x-text="account.balance_difference"></span>
                                                </template>
                                                <template x-if="account.balance_difference_float > 0.0">
                                                    <span class="money-positive" x-text="account.balance_difference"></span>
                                                </template>
                                                <template x-if="account.balance_difference_float < 0.0">
                                                    <span class="money-negative" x-text="account.balance_difference"></span>
                                                </template>
                                            </span>
                                        </template>
                                        <template x-if="convertToPrimary && account.primary_currency_id !== account.currency_id">
                                            <span>
                                                <template x-if="0.0 === account.balance_difference_float">
                                                    <span>~ <span class="money-neutral" x-text="account.pc_balance_difference"></span></span>
                                                </template>
                                                <template x-if="account.balance_difference_float > 0.0">
                                                    <span>~ <span class="money-positive" x-text="account.pc_balance_difference"></span></span>
                                                </template>
                                                <template x-if="account.balance_difference_float < 0.0">
                                                    <span>~ <span class="money-negative" x-text="account.pc_balance_difference"></span></span>
                                                </template>
                                                   <template x-if="0.0 === account.balance_difference_float">
                                                        <span>(<span class="money-neutral" x-text="account.balance_difference"></span>)</span>
                                                    </template>
                                                    <template x-if="account.balance_difference_float > 0.0">
                                                        <span>(<span class="money-positive" x-text="account.balance_difference"></span>)</span>
                                                    </template>
                                                    <template x-if="account.balance_difference_float < 0.0">
                                                        <span>(<span class="money-negative" x-text="account.balance_difference"></span>)</span>
                                                    </template>
                                            </span>
                                        </template>
                                    </td>
                                    <td class="justify-content-end">
                                        <div class="dropdown">
                                            <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button"
                                                    :id="'action_menu_' + account.id" data-bs-toggle="dropdown"
                                                    aria-expanded="false">
                                                {{ __('firefly.actions') }}
                                            </button>
                                            <ul class="dropdown-menu" :aria-labelledby="'action_menu_' + account.id">
                                                <li><a class="dropdown-item"
                                                       :href="'./accounts/edit/' + account.id + '?_from={{ urlencode($FF3_FROM) }}'"><span
                                                            class="bi bi-pencil"></span> {{ __('firefly.edit') }}</a></li>
                                                <li><a class="dropdown-item"
                                                       :href="'./accounts/delete/' + account.id + '?_from={{ urlencode($FF3_FROM) }}'"><span
                                                            class="bi bi-trash"></span> {{ __('firefly.delete') }}</a></li>
                                                <template x-if="'asset' === objectType">
                                                    <li><a class="dropdown-item"
                                                           :href="'./accounts/reconcile/' + account.id + '/index'"><span
                                                                class="bi bi-check"></span> {{ __('firefly.reconcile_this_account') }}
                                                        </a></li>
                                                </template>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                            </tbody>
                            <tfoot>
                            <template x-for="row in data.summaryRows" :key="row.key">
                                <tr>
                                    <td>&nbsp;</td>
                                    <td class="text-end">
                                        <template x-if="'positive' === row.kind">
                                            <small>{{ trans('firefly.positive_sum') }}<span x-text="row.label"></span></small>
                                        </template>
                                        <template x-if="'negative' === row.kind">
                                            <small>{{ trans('firefly.negative_sum') }}<span x-text="row.label"></span></small>
                                        </template>
                                        <template x-if="'total' === row.kind">
                                            <small><strong>{{ trans('firefly.total') }}<span x-text="row.label"></span></strong></small>
                                        </template>
                                    </td>
                                    <td class="d-lg-table-cell d-none">&nbsp;</td>
                                    <td>&nbsp;</td>
                                    <td class="text-end"><span :class="row.balance.cls" x-text="row.balance.text"></span></td>
                                    <td class="text-end">
                                        <strong><span :class="row.available.cls" x-text="row.available.text"></span></strong>
                                        <template x-if="'' !== row.piggy">
                                            <small class="d-block text-muted"><span class="account-amount" x-text="row.piggy"></span> {{ trans('firefly.fork_in_piggy_banks') }}</small>
                                        </template>
                                    </td>
                                    <td class="d-md-table-cell d-none">&nbsp;</td>
                                    <td class="d-lg-table-cell d-none">&nbsp;</td>
                                    <td class="text-end d-lg-table-cell d-none"><span :class="row.diff.cls" x-text="row.diff.text"></span></td>
                                    <td>&nbsp;</td>
                                </tr>
                            </template>
                            <template
                                x-if="data.items.length > 0 && 'liabilities' === objectType">
                                <tr>
                                    <td colspan="3">&nbsp;</td>
                                    <template x-if="'asset' === objectType">
                                        <td>&nbsp;</td>
                                    </template>
                                    <template x-if="'liabilities' === objectType">
                                        <td colspan="3">&nbsp;</td>
                                    </template>
                                    <template x-if="'liabilities' !== objectType">
                                        <td class="text-end">
                                            <template x-for="(sum, code) in sums">
                                        <span>
                                            <template x-if="sum > 0">
                                                <span>
                                                <span class="money-positive" x-text="formatMoney(sum, code)"></span>
                                                    <br>
                                                </span>
                                            </template>
                                            <template x-if="sum < 0">
                                                <span>
                                                <span class="money-negative" x-text="formatMoney(sum, code)"></span>
                                                    <br>
                                                </span>
                                            </template>
                                        </span>
                                            </template>
                                        </td>
                                    </template>
                                    <template x-if="'liabilities' === objectType">
                                        <td class="text-end">
                                            <template x-for="(sum, code) in debts[tableId]">
                                        <span>
                                            <template x-if="sum > 0">
                                                <span>
                                                <span class="money-positive" x-text="formatMoney(sum, code)"></span>
                                                    <br>
                                                </span>
                                            </template>
                                            <template x-if="sum < 0">
                                                <span>
                                                <span class="money-negative" x-text="formatMoney(sum, code)"></span>
                                                    <br>
                                                </span>
                                            </template>
                                        </span>
                                            </template>
                                        </td>
                                    </template>
                                    <td class="d-md-table-cell d-none">&nbsp;</td> <!-- is active column -->
                                    <template x-if="'liabilities' !== objectType">
                                        <td class="d-lg-table-cell d-none">&nbsp;</td> {{-- last activity column --}}
                                    </template>
                                    <td class="text-end d-lg-table-cell d-none">
                                        <template x-for="(sum, code) in differences[tableId]">
                                        <span>
                                            <template x-if="sum > 0">
                                                <span>
                                                <span class="money-positive" x-text="formatMoney(sum, code)"></span>
                                                    <br>
                                                </span>
                                            </template>
                                            <template x-if="sum < 0">
                                                <span>
                                                <span class="money-negative" x-text="formatMoney(sum, code)"></span>
                                                    <br>
                                                </span>
                                            </template>
                                        </span>
                                        </template>
                                    </td>
                                    <template x-if="'liabilities' === objectType">
                                        <td>&nbsp;</td>
                                    </template>

                                    <template x-if="'liabilities' !== objectType">
                                        <td>&nbsp;</td>
                                    </template>
                                </tr>
                            </template>
                            </tfoot>
                        </table>
                        </div>
                        <p x-show="true === sortableTable.loadingNewSorts[tableId]" class="m-2 text-center">
                            <span class="spinner-border spinner-border-sm" role="status">
                                <span class="visually-hidden">{{ __('firefly.thinking') }}</span>
                            </span>
                        </p>
                        <x-elements.alpine.page-navigation />
                    </div>
                    <div class="card-footer">
                        <div class="col text-end">
                            <a :href="'{{ route('accounts.create', [$objectType]) . '?_from=' . urlencode($FF3_FROM) }}&amp;object_group_id=' + data.object_group_id" class="btn btn-sm btn-outline-success">
                                <span class="bi bi-plus-circle"></span> {{ __('firefly.make_new_'. $objectType . '_account') }}
                            </a>
                        </div>
                    </div>

                </div>
            </div>
        </template>
        </template>

        <template x-if="0 === groupedObjects.length && true === active">
            <p class="text-center"><small>
                    <em>
                        <a href="{{ route('accounts.inactive.index', $objectType) }}">
                        <span
                            x-text="i18next.t('firefly.may_inactive_accounts_link')"></span>
                        </a>
                    </em>
                </small>
            </p>
        </template>
        <template x-if="0 !== groupedObjects.length && true === active">
            <p class="text-center"><small>
                    <em>
                        <a href="{{ route('accounts.inactive.index', $objectType) }}">
                            <span x-text="i18next.t('firefly.inactive_account_link_js')"></span>
                        </a>
                    </em>
                </small>
            </p>
        </template>
        <template x-if="0 !== groupedObjects.length && false === active">
            <p class="text-center"><small>
                    <em>
                        <a href="{{ route('accounts.index', $objectType) }}"><span
                                x-text="i18next.t('firefly.active_account_link')"></span></a>
                    </em>
                </small>
            </p>
        </template>
        <template x-if="0 === groupedObjects.length && false === active">
            <p class="text-center"><small>
                    <em><a href="{{ route('accounts.index', $objectType) }}">
                        <span
                            x-text="i18next.t('firefly.no_inactive_accounts', {url: ''})"></span>
                        </a>
                    </em>
                </small>
            </p>
        </template>
    </div>
@endsection
@section('scripts')
    @vite(['js/pages/accounts/index.js'])
@endsection

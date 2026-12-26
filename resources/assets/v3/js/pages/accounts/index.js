/*
 * show.js
 * Copyright (c) 2026 james@firefly-iii.org
 *
 * This file is part of Firefly III (https://github.com/firefly-iii).
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

import "../../boot/bootstrap.js";
import sidebar from "../shared/sidebar.js";
import dates from "../shared/dates.js";
import Alpine from "@alpinejs/csp";
import { getVariable } from "../../store/get-variable.js";
import Put from "../../api/model/account/put.js";
import Get from "../../api/model/account/get.js";
import PiggyBankGet from "../../api/model/piggy-bank/get.js";
import formatDate from "../../util/format-date.js";
import formatMoney from "../../util/format-money.js";
import i18next from "i18next";
import { addDrag } from "../shared/drag-and-droppable-rows.js";
import mountAccountColumnWidths from "./column-widths.js";
import {
    initFromLocalStorage,
    initFromQueryParams,
    sortGroupedObjects,
    respondToSortChange,
    storeFilterAndSort,
    launchSortableTable,
    getSortInstructions,
    updateHistory,
} from "../shared/sortable-tables.js";

window.enableDates = true;

let index = function () {
    return {
        // necessary for index
        listPageSize: 50,
        objectType: "invalid",
        i18next: null,
        anonymous: false,
        loadingPage: true,
        convertToPrimary: false,
        active: true,
        sums: {},
        debts: {},
        differences: {},
        count: 0,
        reservedAccounts: null,

        // grouped objects per object group.
        groupedObjects: {},

        // default settings for sortable tables.
        storageKey: "",
        defaultSortColumns: { main: "order" },
        defaultSortDirections: { main: "asc" },
        defaultPages: { main: 1 },
        defaultFilters: {},
        pageNavUrl: "./accounts/",
        filter: {},

        // sort functions, imported
        formatMoney: formatMoney,
        updateHistory: updateHistory,
        initFromLocalStorage: initFromLocalStorage,
        initFromQueryParams: initFromQueryParams,
        storeFilterAndSort: storeFilterAndSort,
        respondToSortChange: respondToSortChange,
        launchSortableTable: launchSortableTable,
        getSortInstructions: getSortInstructions,

        sortableTable: null,
        refreshAccountTables: null,

        init() {
            // prepare some variables.
            const address = window.location.href.split("?")[0].split("/");
            this.objectType = address[address.length - 1].substring(0, 15);
            this.refreshAccountTables = mountAccountColumnWidths(this.$root, this.objectType);
            this.defaultSortColumns =
                "expense" === this.objectType || "revenue" === this.objectType
                    ? { main: "name" }
                    : this.defaultSortColumns;
            this.storageKey = "accounts-" + this.objectType + (this.active ? "-active" : "-inactive");
            this.i18next = i18next;
            this.anonymous = window.store.get("anonymous");
            this.pageNavUrl = "./accounts/" + this.objectType;
            this.active = "inactive-accounts" !== address[address.length - 2];

            // basic count for empty page thing.
            new Get()
                .list({
                    type: this.objectType,
                    limit: 1,
                    page: 1,
                })
                .then((response) => {
                    this.count = response.data.data.length;
                    // the tables only render once count is known, so (re)attach the column grips here too.
                    this.$nextTick(() => this.refreshAccountTables());
                });

            this.initFromLocalStorage();
            this.initFromQueryParams();

            // watch for changes in the sortable table instructions.
            document.addEventListener("sortable-table-sort-change", this.respondToSortChange.bind(this));

            // respond to drag and drop.
            getVariable("listpagesize").then((listPageSize) => {
                this.listPageSize = listPageSize;
                this.downloadObjects(null);
                document.addEventListener("firefly-iii-drag-complete", (e) => {
                    for (let i = 0; i < e.detail.length; i++) {
                        if (Object.hasOwn(e.detail, i)) {
                            let item = e.detail[i];
                            if (item.order !== item.currentOrder) {
                                // PUT new order to system.
                                new Put().put({ order: item.order }, { id: item.id });

                                // save new order as current order in the row.
                                document
                                    .querySelector(`tr[data-id="${item.id}"]`)
                                    .setAttribute("data-current-order", item.order);
                            }
                        }
                    }
                    this.loadingPage = false;
                });
            });
        },

        submitInlineEdit(id, field, value) {
            // console.log("submitInlineEdit(#" + id + ', "' + field + '", "' + value + '")');
            // this.groupedObjects[tableId].items
            let tableId;
            for (tableId in this.groupedObjects) {
                if (Object.hasOwn(this.groupedObjects, tableId)) {
                    for (let i = 0; i < this.groupedObjects[tableId].items.length; i++) {
                        if (id === this.groupedObjects[tableId].items[i].id) {
                            // submit, only change when comes back OK.
                            // needs loading screen?
                            let put = new Put();
                            let submission = {};
                            submission[field] = value;
                            put.put(submission, { id: id })
                                .then(() => {
                                    this.groupedObjects[tableId].items[i][field] = value;
                                })
                                .catch((e) => {
                                    console.error(e);
                                });

                            // console.log('Found account', this.groupedObjects[tableId].items[i]);
                        }
                    }
                }
            }
            // console.log("Done met submitInlineEdit");
        },

        prepareSumArrays(group, code) {
            this.sums[group] = this.sums[group] ?? {};
            this.differences[group] = this.differences[group] ?? {};
            this.debts[group] = this.debts[group] ?? {};

            // now add for code:
            this.sums[group][code] = this.sums[group][code] ?? 0;
            this.differences[group][code] = this.differences[group][code] ?? 0;
            this.debts[group][code] = this.debts[group][code] ?? 0;
        },
        filterAmounts(account) {
            // overrule some amounts, set them to zero when "this.anonymous" is true.
            if (this.anonymous) {
                account.attributes.balance_difference = "0";
                account.attributes.current_balance = "0";
                account.attributes.debt_amount = "0";
                account.attributes.pc_balance_difference = "0";
                account.attributes.pc_current_balance = "0";
                account.attributes.pc_debt_amount = "0";
            }
            return account;
        },
        createParsedAndFloatingAmounts(account, code, prefix) {
            let keys = ["balance_difference", "current_balance", "debt_amount"];
            for (let i = 0; i < keys.length; i++) {
                let key = keys[i];
                account.attributes[prefix + key + "_formatted"] = formatMoney(
                    account.attributes[prefix + key],
                    code,
                    true,
                );
                account.attributes[prefix + key + "_float"] = parseFloat(account.attributes[prefix + key]);
            }
            return account;
        },
        downloadObjects(tableId) {
            let downloadParams = {};
            const locale = window.store.get("locale");
            let downloadedObjectGroups = {};
            const fallBackId = null === tableId ? "ungrouped" : tableId;
            let sort = this.getSortInstructions(tableId);
            let page;
            let start = window.store.get("start");
            let end = window.store.get("end");
            if (null === tableId) {
                this.convertToPrimary = window.store.get("convert_to_primary");

                // reset ALL
                this.groupedObjects = {};
                this.sums = {};
                this.debts = {};
                this.differences = {};

                const defaultFilters = Alpine.raw(this.defaultFilters);
                let filter = JSON.parse(JSON.stringify(this.filter))["main"] ?? {};

                if (Object.hasOwn(defaultFilters, "ungrouped")) {
                    filter = defaultFilters.ungrouped ?? {};
                }

                // the sort instructions must be part of the group somehow?
                // "main" is not the same as "ungrouped", main is the starting point.

                page = 1;
                if (null !== this.sortableTable) {
                    page = this.sortableTable.pages["ungrouped"];
                }
                downloadParams = {
                    active: this.active,
                    sort: sort,
                    limit: 1337,
                    page: page, // because we download ALL.
                    type: this.objectType,
                    start: start,
                    filter: filter,
                    end: end,
                };
            }
            if (null !== tableId) {
                this.sums[tableId] = {};
                this.debts[tableId] = {};
                this.differences[tableId] = {};

                page = this.sortableTable.pages[tableId];
                let filter = JSON.parse(JSON.stringify(this.filter))[tableId];
                filter.object_group_id = 0;
                if ("ungrouped" !== tableId) {
                    filter.object_group_id = parseInt(tableId.split("_")[1]);
                }
                downloadParams = {
                    active: this.active,
                    sort: sort,
                    page: page, // because we download ALL.
                    type: this.objectType,
                    start: start,
                    filter: filter, // same.
                    end: end,
                };
            }
            Promise.all([new Get().list(downloadParams), this.loadReservedAccounts()])
                .then(([response, reserved]) => {
                    // console.log("After download", downloadParams);
                    // safety catch for search.
                    if (null !== this.sortableTable) {
                        this.sortableTable.totalPages[fallBackId] = parseInt(response.data.meta.pagination.total_pages);
                        const length = response.data.data.length;
                        if (
                            this.sortableTable.totalPages[fallBackId] < this.sortableTable.pages[fallBackId] &&
                            0 === length
                        ) {
                            this.sortableTable.pages[fallBackId] = this.sortableTable.totalPages[fallBackId];
                            // console.log("Call downloadObjects again because page is too high for tableId " + tableId);
                            this.downloadObjects(tableId);
                        }
                    }

                    // for "ungrouped", we know the object group id, we can at least prepare that array.
                    if (!Object.hasOwn(downloadedObjectGroups, "ungrouped")) {
                        let specificSort = this.getSortInstructions("ungrouped");
                        downloadedObjectGroups["ungrouped"] = {
                            group: "ungrouped",
                            object_group_id: 0,
                            sortInstructions: sort,
                            specificSortInstructions: specificSort,
                            differentSortInstructions: specificSort !== sort,
                            page: page,
                            id: 0,
                            title: "ungrouped",
                            order: 0,
                            items: [],
                            total: 0,
                        };
                    }

                    // process all accounts in this search result.
                    // console.log(
                    //     "Have " + response.data.data.length + " accounts in this search result for tableId " + tableId,
                    // );
                    for (let i = 0; i < response.data.data.length; i++) {
                        if (Object.hasOwn(response.data.data, i)) {
                            let current = this.filterAmounts(response.data.data[i]);
                            let objectGroupTitle = current.attributes.object_group_title;
                            let objectGroupId =
                                null === current.attributes.object_group_id
                                    ? 0
                                    : parseInt(current.attributes.object_group_id);
                            let group = "ungrouped";

                            if (0 !== objectGroupId && null !== objectGroupTitle) {
                                group = "group_" + objectGroupId;
                            }

                            if (!Object.hasOwn(downloadedObjectGroups, group)) {
                                let specificSort = this.getSortInstructions(group);
                                downloadedObjectGroups[group] = {
                                    group: group,
                                    sortInstructions: sort,
                                    object_group_id: objectGroupId,
                                    specificSortInstructions: specificSort,
                                    differentSortInstructions: specificSort !== sort,
                                    id:
                                        null === current.attributes.object_group_id
                                            ? 0
                                            : parseInt(current.attributes.object_group_id),
                                    title:
                                        null === current.attributes.object_group_title
                                            ? "ungrouped"
                                            : current.attributes.object_group_title,
                                    order:
                                        null === current.attributes.object_group_order
                                            ? 0
                                            : parseInt(current.attributes.object_group_order),
                                    items: [],
                                    total: 0,
                                };
                            }
                            downloadedObjectGroups[group].total += 1;

                            // we will stop adding items to this group once the list page size is reached.
                            // unless we must do a resorting later on.
                            if (
                                downloadedObjectGroups[group].items.length >= this.listPageSize &&
                                false === downloadedObjectGroups[group].differentSortInstructions
                            ) {
                                continue;
                            }

                            let cc = current.attributes.currency_code;
                            let pcc = current.attributes.primary_currency_code;
                            this.prepareSumArrays(group, cc);
                            this.prepareSumArrays(group, pcc);

                            // add formatted amount property.
                            current = this.createParsedAndFloatingAmounts(current, cc, "");
                            current = this.createParsedAndFloatingAmounts(current, pcc, "pc_");
                            //console.log(current);

                            if (!this.convertToPrimary) {
                                this.sums[group][cc] += current.attributes.current_balance_float;
                                this.debts[group][cc] += current.attributes.debt_amount_float;
                                this.differences[group][cc] += current.attributes.balance_difference_float;
                            }
                            if (this.convertToPrimary) {
                                this.sums[group][pcc] += current.attributes.pc_current_balance_float;
                                this.debts[group][pcc] += current.attributes.pc_debt_amount_float;
                                this.differences[group][pcc] += current.attributes.pc_balance_difference_float;
                            }
                            const activity = current.attributes.last_activity;
                            const noLastActivity = activity === null;
                            const lastActivity = noLastActivity
                                ? i18next.t("firefly.never")
                                : formatDate(activity, i18next.t("config.month_and_day_fns", { lng: locale }), locale);
                            const lastActivityTitle = noLastActivity
                                ? ""
                                : formatDate(activity, i18next.t("config.date_time_fns_short", { lng: locale }), locale);
                            const lastActivityTimestamp = noLastActivity ? 0 : new Date(activity).getTime();
                            // console.log('ID is', parseInt(current.id));
                            let account = {
                                id: parseInt(current.id),
                                name: current.attributes.name,
                                object_group_id: parseInt(current.attributes.object_group_id),
                                object_group_title: current.attributes.object_group_title,
                                location: null !== current.attributes.longitude && null !== current.attributes.latitude,
                                has_attachments: current.attributes.has_attachments,
                                role: current.attributes.account_role,
                                iban: this.addSpaces(current.attributes.iban),
                                account_number: current.attributes.account_number,
                                is_payment_processor: current.attributes.is_payment_processor,

                                currency_id: parseInt(current.attributes.currency_id),
                                primary_currency_id: parseInt(current.attributes.primary_currency_id),
                                currency_code: cc,
                                currency_name: current.attributes.currency_name,

                                active: current.attributes.active,
                                last_activity: lastActivity,
                                last_activity_title: lastActivityTitle,
                                last_activity_timestamp: lastActivityTimestamp,
                                no_last_activity: noLastActivity,

                                current_balance: current.attributes.current_balance_formatted,
                                current_balance_float: current.attributes.current_balance_float,
                                pc_current_balance: current.attributes.pc_current_balance_formatted,
                                pc_current_balance_float: current.attributes.pc_current_balance_float,

                                // current_balance: '1',
                                // current_balance_float: 2,
                                // pc_current_balance: '3',
                                // pc_current_balance_float: 4,

                                balance_difference: current.attributes.balance_difference_formatted,
                                balance_difference_float: current.attributes.balance_difference_float,
                                pc_balance_difference: current.attributes.pc_balance_difference_formatted,
                                pc_balance_difference_float: current.attributes.pc_balance_difference_float,

                                current_debt: current.attributes.debt_amount_formatted,
                                current_debt_float: current.attributes.debt_amount_float,
                                pc_current_debt: current.attributes.pc_debt_amount_formatted,
                                pc_current_debt_float: current.attributes.pc_debt_amount_float,

                                liability_type: i18next.t("firefly.account_type_" + current.attributes.liability_type),
                                liability_direction: i18next.t(
                                    "firefly.liability_direction_" + current.attributes.liability_direction + "_short",
                                ),
                                liability_interest: current.attributes.interest,
                                liability_interest_period: i18next
                                    .t("firefly.interest_calc_" + (current.attributes.interest_period ?? ""))
                                    .toLowerCase(),
                            };
                            downloadedObjectGroups[group].items.push(account);
                        }
                    }
                    // after downloading and parsing, THEN do init.
                    // initialize sortable table.
                    if (null !== tableId) {
                        this.sortableTable.loadingNewSorts[tableId] = false;
                        const group = this.groupedObjects[tableId];
                        group.items = downloadedObjectGroups[tableId]?.items ?? [];
                        group.summaryRows = this.buildAvailableSummary(group.items, reserved);
                    }

                    if (null === tableId) {
                        downloadedObjectGroups = sortGroupedObjects(downloadedObjectGroups, this.listPageSize);
                        for (const group of Object.values(downloadedObjectGroups)) {
                            group.summaryRows = this.buildAvailableSummary(group.items, reserved);
                        }
                        this.launchSortableTable(downloadedObjectGroups);
                    }
                })
                .then(() => {
                    const tBodies = document.querySelectorAll(".sortable tbody");
                    tBodies.forEach((tbody) => {
                        addDrag(tbody);
                    });

                    // check for collapsed cards:
                    document.querySelectorAll(".accounts-card").forEach(function (v) {
                        let key = v.dataset.group + v.dataset.type;
                        let configName = "account-card-collapse-" + key;

                        // also listen for close and open.
                        v.addEventListener("collapsed.lte.card-widget", function (e) {
                            var box = e.currentTarget;
                            let key = box.dataset.group + box.dataset.type;
                            let configName = "account-card-collapse-" + key;
                            window.store.set(configName, "collapsed");
                        });
                        v.addEventListener("expanded.lte.card-widget", function (e) {
                            var box = e.currentTarget;
                            let key = box.dataset.group + box.dataset.type;
                            let configName = "account-card-collapse-" + key;
                            window.store.set(configName, "expanded");
                        });

                        if ("collapsed" === window.store.get(configName)) {
                            v.classList.add("collapsed-card");
                        }
                    });

                    this.loadingPage = false;
                    this.$nextTick(() => this.refreshAccountTables());
                });
        },

        loadReservedAccounts() {
            if ("asset" !== this.objectType || this.anonymous) {
                return {};
            }
            this.reservedAccounts ??= (async () => {
                const getter = new PiggyBankGet();
                const reserved = {};
                let page = 1;
                let totalPages;
                do {
                    const { data } = await getter.list({ page, limit: 100 });
                    for (const piggy of data.data) {
                        for (const account of piggy.attributes.accounts ?? []) {
                            const amount = Number(account.current_amount);
                            if (Number.isFinite(amount) && amount !== 0) {
                                reserved[account.account_id] ??= [];
                                reserved[account.account_id].push({ id: piggy.id, name: piggy.attributes.name, amount });
                            }
                        }
                    }
                    totalPages = Number(data.meta.pagination.total_pages);
                    page += 1;
                } while (page <= totalPages);
                return reserved;
            })().catch(() => {
                this.reservedAccounts = null;
                return {};
            });
            return this.reservedAccounts;
        },

        buildAvailableSummary(accounts, reserved) {
            if ("asset" !== this.objectType) {
                return [];
            }
            const totals = new Map();
            const round = (value) => Math.round(value * 100) / 100;
            const cell = (value, code) => ({
                text: formatMoney(value, code),
                cls: value > 0 ? "money-positive" : value < 0 ? "money-negative" : "money-neutral",
            });
            for (const account of accounts) {
                const code = account.currency_code;
                const piggies = reserved[account.id] ?? [];
                const held = round(piggies.reduce((sum, piggy) => sum + piggy.amount, 0));
                const balance = account.current_balance_float;
                const difference = account.balance_difference_float;
                const available = round(balance - held);
                account.available = cell(available, code);
                account.piggies = piggies.map((piggy) => ({ ...piggy, amount: formatMoney(-piggy.amount, code) }));
                if (!totals.has(code)) {
                    totals.set(code, { name: account.currency_name ?? code, balance: 0, difference: 0,
                        positive: 0, negative: 0, increases: 0, decreases: 0, held: 0, available: 0 });
                }
                const sum = totals.get(code);
                sum.balance = round(sum.balance + balance);
                sum.difference = round(sum.difference + difference);
                sum.positive = round(sum.positive + Math.max(balance, 0));
                sum.negative = round(sum.negative + Math.min(balance, 0));
                sum.increases = round(sum.increases + Math.max(difference, 0));
                sum.decreases = round(sum.decreases + Math.min(difference, 0));
                sum.held = round(sum.held + held);
                sum.available = round(sum.available + available);
            }

            const rows = [];
            for (const [code, sum] of totals) {
                const empty = { text: "", cls: "" };
                const label = ` (${sum.name})`;
                if (sum.positive !== 0) {
                    rows.push({ key: `${code}-positive`, kind: "positive", label, balance: cell(sum.positive, code),
                        diff: cell(sum.increases, code), available: empty, piggy: "" });
                }
                if (sum.negative !== 0) {
                    rows.push({ key: `${code}-negative`, kind: "negative", label, balance: cell(sum.negative, code),
                        diff: cell(sum.decreases, code), available: empty, piggy: "" });
                }
                rows.push({ key: `${code}-total`, kind: "total", label, balance: cell(sum.balance, code),
                    diff: cell(sum.difference, code), available: cell(sum.available, code),
                    piggy: sum.held !== 0 ? formatMoney(sum.held, code) : "" });
            }
            return rows;
        },

        addSpaces(iban) {
            if (null === iban) {
                return "";
            }
            return iban.match(/.{1,4}/g).join(" ");
        },
    };
};

const comps = {
    index,
    sidebar,
    dates,
};

function loadPage(comps) {
    Object.keys(comps).forEach((comp) => {
        let data = comps[comp]();
        Alpine.data(comp, () => data);
    });
    Alpine.start();
}

// wait for load until bootstrapped event is received.
document.addEventListener("firefly-iii-bootstrapped", () => {
    loadPage(comps);
});
// or is bootstrapped before event is triggered.
if (window.bootstrapped) {
    loadPage(comps);
}

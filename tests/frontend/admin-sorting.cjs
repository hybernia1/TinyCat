"use strict";
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const handlers = {}, calls = [], applied = [], target = { id: "users-list", dataset: {} };
const menuSteps = [];
let trackMenu = false;
const document = { querySelector: () => target, addEventListener(name, fn) { handlers[name] = fn; } };
class FormData extends Map { constructor(form) { super(form.fields); } }
const T = {
  dom: { find: () => target, emit() {} },
  lifecycle: { register() {}, hydrate() { if (trackMenu) menuSteps.push('hydrate'); } },
  api: { unwrap: response => response.data, errors: () => null, details: () => ({}), async request(url, options) { calls.push({ url, options }); return { data: { url } }; } },
  forms: { data: (form, submitter) => new FormData(form, submitter), canSubmit: () => true, validate: () => true, clearErrors() {}, applyErrors() {}, focusInvalid() {}, reset() {}, markClean() {}, loading() {}, dirty: () => [], confirmDiscard: async () => true },
  i18n: { label: key => key }, actions: {}, dialog: {},
  modules: { result(_source, response, target) { applied.push(response.data.url); return [target]; } }, toasts: { show() {} }
};
T.forms.request = (_source, url, options) => T.api.request(url, options);
const formServices = T.forms;
const window = {
  TinyCat: T, location: new URL("https://tinycat.test/admin/users?q=old&sort=username&direction=asc&page=3"),
  history: { pushState(_state, _title, url) { window.location = new URL(url, window.location); } }, addEventListener() {}
};
const context = vm.createContext({ window, document, URL, FormData, AbortController });
for (const file of ["App/Core/Ui/assets/runtime/request-lifecycle.js", "App/Core/Ui/assets/runtime/urls.js", "App/Core/Ui/assets/runtime/navigation.js", "App/Core/Ui/assets/list-navigation.js", "App/Core/Ui/assets/form-requests.js", "App/Core/Ui/assets/ajax-bindings.js"]) {
  if (file.endsWith("ajax-bindings.js")) Object.assign(T.forms, formServices);
  vm.runInContext(fs.readFileSync(path.resolve(__dirname, "../..", file), "utf8").replace(/^import .*;\r?\n/gm, ""), context);
}
T.lists.register("/admin/users", { target: "#users-list", keepQuery: ["sort", "direction"], url: () => "/api/users" + window.location.search, apply: (target, data) => T.modules.result({}, data, target) });
T.ajax.init();
function link(url, history, method = "GET") {
  const source = { dataset: { ajaxTarget: "#users-list", history, method }, getAttribute: name => name === "href" ? url : null };
  return { target: { closest: () => source }, preventDefault() {} };
}
(async function () {
  const result = T.modules.result;
  trackMenu = true;
  T.popovers = { capture() { if (trackMenu) { menuSteps.push('capture'); return {key:'sort:#users-list'}; } return null; }, restore(state) { assert.equal(state.key, 'sort:#users-list'); menuSteps.push('restore'); } };
  T.modules.result = (...args) => { if (trackMenu) menuSteps.push('render'); return result(...args); };
  await handlers.click(link("/api/users?q=old&sort=username&direction=desc&page=1", "/admin/users?q=old&sort=username&direction=desc&page=1"));
  assert.deepEqual(menuSteps, ['capture','render','hydrate','restore'], 'Open sorting menus are restored after the AJAX result and new controls are hydrated.');
  trackMenu = false;
  assert.equal(window.location.searchParams.get("direction"), "desc");
  assert.equal(window.location.searchParams.get("page"), "1");
  const form = { fields: [["q", "new"], ["role", "user"]], dataset: { ajaxTarget: "#users-list", apiMethod: "GET", history: "/admin/users" }, getAttribute: name => name === "action" ? "/api/users" : "get" };
  await handlers.submit({ target: { closest: () => form }, preventDefault() {} });
  const filtered = new URL(calls.at(-1).url, window.location);
  assert.equal(filtered.searchParams.get("q"), "new");
  assert.equal(filtered.searchParams.get("role"), "user");
  assert.equal(filtered.searchParams.get("sort"), "username");
  assert.equal(filtered.searchParams.get("direction"), "desc");
  assert.equal(window.location.searchParams.get("sort"), "username");
  await handlers.click(link("/api/users/1", "", "DELETE"));
  assert.equal(calls.at(-1).options.method, "DELETE");
  assert.equal(new URL(calls.at(-1).url, window.location).searchParams.get("direction"), "desc");
  const pending = [];
  T.api.request = url => new Promise(resolve => pending.push(() => resolve({ data: { url } })));
  const first = handlers.click(link("/api/users?sort=role&direction=asc", "/admin/users?sort=role&direction=asc"));
  await new Promise(resolve => setImmediate(resolve));
  const second = handlers.click(link("/api/users?sort=status&direction=desc", "/admin/users?sort=status&direction=desc"));
  await new Promise(resolve => setImmediate(resolve));
  pending[1](); await second; pending[0](); await first;
  assert.equal(window.location.searchParams.get("sort"), "status");
  assert.match(applied.at(-1), /sort=status/);
  const lists = require("./fixtures/list-fixture.cjs")();
  lists.T.api.request = async url => ({ data: { url, items: [url] }, meta: { pagination: { page: 1, per_page: 25 } } });
  for (const [route, api] of [["/admin/social/bots/sources", "/api/social/bots/sources"], ["/admin/social/moderation/reports", "/api/social/moderation/reports"], ["/admin/cron", "/api/scheduler/tasks"], ["/admin/users", "/api/users"]]) {
    lists.window.location = new URL("https://tinycat.test" + route + "?sort=status&direction=desc");
    await lists.T.navigation.restore();
    assert.equal(lists.rendered.at(-1).data.url, api + "?sort=status&direction=desc", "History restoration retains sorting: " + route);
  }
  console.log("PASS AJAX sorting, filter and mutation persistence, history and stale responses");
}()).catch(error => { console.error(error); process.exitCode = 1; });

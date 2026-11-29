"use strict";
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const source = fs.readFileSync(path.join(__dirname, "../../App/Modules/Social/assets/status/feed-loader.js"), "utf8").replace(/^import .*;\r?\n/gm, "");
async function paginationOperation() {
  let resolve, applied=0, finished=0;
  const T={dom:{find:()=>null},ui:{pagination:response=>response.meta.pagination},lifecycle:{register(){}},api:{request:()=>new Promise(yes=>{resolve=yes;})}};
  const context=vm.createContext({window:{TinyCat:T},AbortController});
  for(const file of ['runtime/request-lifecycle.js','page-load.js']) vm.runInContext(fs.readFileSync(path.join(__dirname,'../../App/Core/Ui/assets',file),'utf8').replace(/^import .*;\r?\n/gm,''),context);
  const button={dataset:{},isConnected:true}, options={button,url:'/page',append(){applied++;},next(){applied++;},done(){finished++;},error(){throw Error('stale error');}};
  const stale=T.ui.loadPage(options);assert.equal(button.disabled,true);T.requests.cancel(button);resolve({data:{},meta:{pagination:{next_url:'/next'}}});await stale;
  assert.equal(applied,0,'Cancelled pagination cannot append or change its next URL');assert.equal(button.disabled,false);
  const last=T.ui.loadPage(options);resolve({data:{},meta:{pagination:{next_url:'/ignored',done:true}}});await last;
  assert.equal(finished,1,'An explicit terminal page wins over a next URL');assert.equal(applied,1);
}
(async function () {
  await paginationOperation();
  let checks = 0;
  for (const kind of ["posts", "entities"]) {
    const errors = [], renders = [];
    const card = id => ({ dataset: kind === "entities" ? { feedId: String(id) } : { statusId: String(id) }, classList: { contains: name => name === "status-card" && kind !== "entities" }, hasAttribute: name => name === "data-feed-item" && kind === "entities" });
    const target = { id: kind === "notifications" ? "notifications-list" : "fixture-results", dataset: kind === "entities" ? { feedComponent: "fixture/items" } : {}, children: [card(1)], appendChild(fragment) { this.children.push(...fragment.children); } };
    const control = { attributes: {}, setAttribute(k,v) { this.attributes[k] = v; }, removeAttribute(k) { delete this.attributes[k]; }, dataset: { statusFeedTarget: "#" + target.id, statusFeedUrl: "/api/social/statuses?context=tag&tag=test&cursor_id=1" }, isConnected: true, classList: { add() {}, remove() {} }, remove() { this.isConnected = false; }, getBoundingClientRect() { return { top: 10000 }; } };
    let response = { data: { items: [{ id: 1 }, { id: 2 }] }, meta: { pagination: { next_url: "/api/social/statuses?context=tag&tag=test&cursor_id=2", done: false } } };
    const fragment = items => { const f = { children: items.map(i => card(i.id)) }; f.children.forEach(n => { n.remove = () => { f.children = f.children.filter(x => x !== n); }; }); return f; };
    const T = { dom: { find: selector => selector === "#" + target.id ? target : null, all: (selector, scope) => selector.includes("data-status-id") ? (scope.children || []) : selector === "[data-status-feed-more]" ? (control.isConnected ? [control] : []) : [] }, api: { request: async () => response, unwrap: r => r.data }, ui: { pagination: r => r.meta.pagination }, i18n: { label: () => "error" }, lifecycle: { register() {}, dispose() {}, hydrate() {} }, navigation: { compact: u => u.pathname + u.search }, components: { render(name, data) { renders.push(name); return fragment(data.items); } }, status: { controllers: {}, fragment(items) { renders.push("status"); return { content: fragment(items) }; } }, notifications: { items(items) { renders.push("notifications"); return fragment(items); } }, toasts: { show: e => errors.push(e) } };
    const window = { TinyCat: T, location: new URL("https://tinycat.test/search"), innerHeight: 800 };
    T.content = { remove: node => node.remove() };
    const context = vm.createContext({ window, document: {}, URL, console, AbortController });
const originalDom = T.dom;
  vm.runInContext(fs.readFileSync(path.join(__dirname, "../../App/Core/Ui/assets/runtime/dom-scope.js"), "utf8").replace(/^import .*;\r?\n/gm, ""), context);
  Object.assign(T.dom, originalDom);
    vm.runInContext(fs.readFileSync(path.join(__dirname, "../../App/Core/Ui/assets/runtime/request-lifecycle.js"), "utf8").replace(/^import .*;\r?\n/gm, ""), context);
    vm.runInContext(fs.readFileSync(path.join(__dirname, "../../App/Core/Ui/assets/page-load.js"), "utf8").replace(/^import .*;\r?\n/gm, ""), context);
    vm.runInContext(source, context, { filename: "feed.js" });
    const feed = T.status.controllers.feed;
    await feed.loadStatusFeedMore(control);
    assert.deepEqual(target.children.map(n => n.dataset.feedId || n.dataset.statusId), ["1", "2"]); checks++;
    assert.equal(control.dataset.statusFeedUrl, response.meta.pagination.next_url); checks++;
    assert.equal(renders[0], kind === "entities" ? "fixture/items" : "status"); checks++;
    response = { data: { items: [] }, meta: { pagination: { next_url: "/api/social/statuses?cursor_id=3", done: false } } };
    await feed.loadStatusFeedMore(control);
    assert.equal(control.isConnected, true); checks++;
    assert.equal(control.dataset.statusFeedUrl, response.meta.pagination.next_url); checks++;
    response = { data: { items: [{ id: 3 }] }, meta: { pagination: { next_url: "", done: true } } };
    await feed.loadStatusFeedMore(control);
    assert.equal(control.isConnected, false); checks++;
    assert.equal(target.children.length, 3); checks++;
    assert.deepEqual(errors, []); checks++;
    const first = feed.statusFeedFirstPageUrl("/api/social/statuses?context=tag&tag=test&cursor_at=2026-01-01&cursor_id=3");
    assert.equal(first, "/api/social/statuses?context=tag&tag=test"); checks++;
  }
  console.log(`PASS shared feed cursor loader (${checks} checks)`);
})().catch(error => { console.error(error); process.exitCode = 1; });

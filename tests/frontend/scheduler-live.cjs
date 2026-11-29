"use strict";
const assert = require("node:assert/strict");
const fs = require("node:fs");
const vm = require("node:vm");
(async function () {
  let tick, resolve, reject, lastSignal, calls = 0, renders = 0, modal = false, focused = false, cleared = false, timers = 0;
  const handlers = {}, initial = { runs: [], pagination: {} };
  const view = { dataset: { schedulerState: JSON.stringify(initial) } };
  const target = { dataset: {}, firstElementChild: view, isConnected: true, contains: () => focused, querySelector: () => null };
  const document = { hidden: false, activeElement: { matches: () => true }, addEventListener: (name, fn) => { handlers[name] = fn; },
    querySelector: selector => selector === "#scheduler-list" ? target : selector === '.modal[data-open="true"]' && modal ? {} : null,
    querySelectorAll: () => [view] };
  const adminDefinitions = JSON.parse(require("node:child_process").execFileSync(process.env.TINYCAT_TEST_PHP || "php", [require("node:path").join(__dirname,"../presentation/fixtures/component-parity.php"),"--admin-definitions"], {encoding:"utf8"}));
  const T = { adminDefinitions, api: { request(url, options) { lastSignal = options.signal; calls++; assert.equal(url, "/api/scheduler/tasks?task=feeds&page=2"); assert.equal(options.cache, "no-store"); return new Promise((yes, no) => { resolve = yes; reject = no; }); } },
    ui: { pagination: response => response.meta.pagination }, lifecycle: { hydrate() {}, register() {} } };
  const window = { TinyCat: T, location: { href: "https://tinycat.test/admin/cron", pathname: "/admin/cron", search: "?task=feeds&page=2" }, setInterval(fn, delay) { timers++; assert.equal(delay, 5000); tick = fn; return 1; }, clearInterval() { cleared = true; } };
  const context = vm.createContext({ window, document, AbortController, URL, URLSearchParams });
  for (const file of ["App/Core/Ui/assets/runtime/request-lifecycle.js", "App/Core/Ui/assets/runtime/urls.js", "App/Core/Ui/assets/runtime/navigation.js", "App/Core/Ui/assets/list-navigation.js", "App/Core/Tasks/assets/controller.js"]) {
    vm.runInContext(fs.readFileSync(require("node:path").join(__dirname, "../..", file), "utf8").replace(/^import .*;\r?\n/gm, ""), context);
  }
  T.scheduler.list = () => { renders++; };
  window.location.href = "https://tinycat.test/admin/cron";
  for (const task of ["article_feeds", "fixture.task_2"]) {
    const source = { dataset: { ajaxAction: "/api/scheduler/tasks/" + task + "/runs" } };
    assert.deepEqual(Array.from(T.scheduler.result(source, { data: initial }, target)), [target]);
  }
  renders = 0;
  T.scheduler.init(); T.scheduler.hydrate(document);
  for (const search of ["", "?redirect=https://evil.test&url=//evil.test", "?q=../../scheduler/triggers/feeds%23x%26task%3Dcleanup&task=feeds&page=2&unknown=1", "?q=%2F%2Fevil.test%5C..%2F%3F%23&status=failed&per_page=50&sort=started_at&direction=desc"]) {
    window.location.search = search;
    const url = new URL(T.scheduler.listUrl(), "https://tinycat.test");
    assert.equal(url.origin, "https://tinycat.test"); assert.equal(url.pathname, "/api/scheduler/tasks"); assert.equal(url.hash, "");
    const input = new URLSearchParams(search);
    for (const key of ["q", "task", "status", "page", "per_page", "sort", "direction"]) { assert.deepEqual(url.searchParams.getAll(key), input.getAll(key)); }
    assert.equal(url.searchParams.has("redirect"), false); assert.equal(url.searchParams.has("url"), false); assert.equal(url.searchParams.has("unknown"), false);
  }
  window.location.search = "?task=feeds&page=2";
  document.hidden = true; await tick(); assert.equal(calls, 0);
  document.hidden = false; modal = true; await tick(); assert.equal(calls, 0);
  modal = false; focused = true; await tick(); assert.equal(calls, 0); focused = false;
  let request = tick(); await tick(); assert.equal(calls, 1);
  resolve({ data: { runs: [] }, meta: { pagination: {} } }); await request; assert.equal(renders, 0);
  request = tick(); target.dataset.apiGeneration = String(Number(target.dataset.apiGeneration) + 1);
  resolve({ data: { runs: [1] }, meta: { pagination: {} } }); await request; assert.equal(renders, 0);
  request = tick(); focused = true;
  resolve({ data: { runs: [1] }, meta: { pagination: {} } }); await request; assert.equal(renders, 0); focused = false;
  request = tick(); window.location.search = "?status=failed";
  resolve({ data: { runs: [1] }, meta: { pagination: {} } }); await request; assert.equal(renders, 0, "A response for previous filters cannot replace the current view.");
  window.location.search = "?task=feeds&page=2";
  request = tick(); reject(new Error("offline")); await request;
  request = tick(); resolve({ data: { runs: [1] }, meta: { pagination: {} } }); await request; assert.equal(renders, 1);
  request = tick();
  T.scheduler.dispose({ contains: () => true }); assert.equal(cleared, true);
  assert.equal(lastSignal.aborted, true, "Disposing a connected scheduler cancels its pending poll");
  resolve({ data: { runs: [2] }, meta: { pagination: {} } }); await request; assert.equal(renders, 1);
  T.scheduler.hydrate(document); assert.equal(timers, 2, "Returning to an initialized view restarts polling.");
  console.log("PASS scheduler requests keep a fixed endpoint, encode allowed filters, preserve polling state and reject stale results");
})().catch(error => { console.error(error); process.exitCode = 1; });

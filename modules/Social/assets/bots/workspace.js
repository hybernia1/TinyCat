// @component-owned: structure is declared in owner catalogs.
import "../../../../Core/Ui/assets/content-updates.js";
import "../../../../Core/Ui/assets/list-navigation.js";
import "../../../../Core/Ui/assets/runtime/dom.js";
import "../../../../Core/Ui/assets/runtime/api-client.js";
import "../../../../Core/Ui/assets/runtime/request-lifecycle.js";
import "../../../../Core/Ui/assets/component-builders.js";
import "../../../../Core/Ui/assets/filters.js";
import "../../../../Core/Ui/assets/tabs.js";
(function () {
  "use strict";
  var T = window.TinyCat, U = T.ui, states = new WeakMap();
  function owner() { return document.querySelector("[data-bot-workspace-id]"); }
  function failed(error) { if (error.name !== "AbortError") { T.toasts.show(error.message, "danger"); } }
  function metadata(state, data) {
    T.content.replaceChildren(state.status, T.components.render("ui/account-status", { status: data.item.status, label: U.text("users.statuses." + data.item.status) }));
  }
  function refreshMetadata(state) {
    var request = T.requests.begin(state.status);
    return T.api.request("/api/social/bots/accounts/" + state.id, { signal: request.signal }).then(function (response) {
      if (request.current()) { metadata(state, response.data); }
    }).catch(function (error) { if (request.current()) { failed(error); } }).finally(request.finish);
  }

  function footer(state) {
    var content = state.active === "account" ? state.actions : state.pagers[state.active];
    Array.from(state.footer.children).forEach(function (node) { if (node !== content && node !== state.actions) { T.lifecycle.dispose(node); } });
    state.footer.replaceChildren();
    if (content) { state.footer.appendChild(content); }
    state.footer.hidden = !content;
  }
  function pagination(root, source) {
    var dialog = owner(), state = dialog && states.get(dialog);
    if (!state) { return; }
    var name = root === state.sources ? "sources" : root === state.posts ? "posts" : root === state.history ? "history" : null;
    if (!name) { return; }
    var pager = root.querySelector(".pagination");
    if (pager) { pager.remove(); }
    state.pagers[name] = pager;
    if (state.active !== name) { return; }
    footer(state);
    if (source && source.closest && source.closest(".pagination")) {
      state.dialog.querySelector(".modal-body").scrollTop = 0;
    }
  }
  function scopedSources(state, response, source) {
    var data = Object.assign({}, response.data, { pagination: U.pagination(response), scoped: true, list_target: "#bot-detail-sources-list" });
    Object.values(data.sorting || {}).forEach(function (heading) { heading.target = data.list_target; heading.history = false; });
    var navigation = data.navigation || {};
    [navigation.previous, navigation.next].concat(navigation.pages || []).forEach(function (link) { if (link) { link.history_url = false; } });
    state.sources.dataset.listUrl = "/api/social/bots/sources?" + new URLSearchParams(Object.assign({}, data.filters, { bot: state.id, page: data.pagination.page || 1, per_page: data.pagination.per_page }));
    T.bots.sources(state.sources, data);
    state.sources.dataset.loaded = "true";
    pagination(state.sources, source);
  }
  function scopedRuns(state, response, source) {
    var data = Object.assign({}, response.data, { pagination: U.pagination(response) });
    state.history.dataset.listUrl = data.url;
    T.content.replaceChildren(state.history, T.components.render("bots/runs-list", data));
    state.history.dataset.loaded = "true";
    pagination(state.history, source);
    var form = T.components.render("bots/run-filter-form", data);
    U.filterPanel(data.filter_modal, form);
  }
  function load(state, name, force) {
    var root = name === "sources" ? state.sources : name === "posts" ? state.posts : name === "history" ? state.history : null;
    if (!root || root.dataset.loading === "true" || root.dataset.loaded === "true" && !force) { return; }
    root.dataset.loading = "true"; root.setAttribute("aria-busy", "true");
    var url = name === "posts" ? root.dataset.botPostsUrl : root.dataset.listUrl, request = T.requests.begin(root);
    T.api.request(url, { signal: request.signal }).then(function (response) {
      if (!request.current() || url !== (name === "posts" ? root.dataset.botPostsUrl : root.dataset.listUrl)) { return; }
      if (name === "sources") { scopedSources(state, response); }
      else if (name === "history") { scopedRuns(state, response); }
      else { T.bots.posts(root, response); root.dataset.loaded = "true"; }
      T.lifecycle.hydrate(root);
    }).catch(function (error) {
      if (request.current() && error.name !== "AbortError" && url === (name === "posts" ? root.dataset.botPostsUrl : root.dataset.listUrl)) {
        var retry = T.components.render("ui/button", { label: U.text("common.refresh"), attributes: { type: "button", "class": "btn btn-secondary" } });
        retry.addEventListener("click", function () { load(state, name, true); });
        T.content.replaceChildren(root, retry); delete state.pagers[name];
        if (state.active === name) { footer(state); }
        failed(error);
      }
    }).finally(function () { if (request.current()) { delete root.dataset.loading; root.removeAttribute("aria-busy"); } request.finish(); });
  }
  function background() {
    ["#bot-accounts-list", "#bots-list", "#bot-queue-list"].forEach(function (selector) {
      var root = document.querySelector(selector);
      if (root) { T.lists.refresh(root); }
    });
  }
  function postUrl(id, query) {
    var params = new URLSearchParams();
    ["q", "source", "publication", "sort", "direction", "page", "per_page"].forEach(function (key) { if (query.has(key)) { params.set(key, query.get(key)); } });
    params.set("scope", "modal");
    return "/api/social/bots/accounts/" + id + "/posts?" + params;
  }
  T.botDetail = {
    modal: function (url, response, id) {
      var data = response.data, botId = Number(data.item.id);
      var form = U.form("/api/social/bots/accounts/" + botId, "PATCH", T.components.render("bots/workspace-form", { resource: data }));
      var dialog = U.adminDialog(id, data.item.username, form);
      dialog.dataset.botWorkspaceId = String(botId);
      var status = T.accounts.dialogTitle(dialog, data.item);
      var lists = T.components.render("bots/workspace-lists", { sources_url: "/api/social/bots/sources?bot=" + botId, runs_url: "/api/social/bots/accounts/" + botId + "/runs", posts_url: postUrl(botId, url.searchParams) });
      var sources = lists.querySelector("#bot-detail-sources-list"), posts = lists.querySelector("#bot-detail-posts-list"), history = lists.querySelector("#bot-detail-runs-list");
      var initial = url.searchParams.get("tab") || (url.searchParams.has("source") || url.searchParams.has("publication") || url.searchParams.has("q") ? "posts" : "account");
      var layout = U.tabbedContent(id, [
        { name: "account", label: "bots.detail_account", icon: "settings" },
        { name: "avatar", label: "account.avatar", icon: "user" },
        { name: "sources", label: "bots.detail_sources", icon: "rss" },
        { name: "history", label: "bots.detail_history", icon: "clock" },
        { name: "posts", label: "bots.detail_posts", icon: "file" }
      ], initial, data.item.username);
      initial = layout.initial;
      var panels = layout.panels, tabButtons = layout.buttons;
      var content = T.components.render("bots/workspace", { tabs: layout.content });
      panels.account.id = "bot-detail-account";
      tabButtons.account.setAttribute("aria-controls", panels.account.id);
      panels.account.append(form); panels.sources.appendChild(sources); panels.history.appendChild(history); panels.posts.appendChild(posts);
      panels.avatar.appendChild(T.components.render("users/avatar-control", { user: data.item }));
      dialog.querySelector(".modal-body").replaceChildren(content);
      var state = { id: botId, dialog: dialog, sources: sources, posts: posts, history: history, status: status, active: initial, footer: dialog.querySelector(".modal-footer"), actions: dialog.querySelector(".modal-editor-actions"), pagers: {}, changed: false };
      states.set(dialog, state); metadata(state, data);
      var tabRoot = U.pinDialogTabs(dialog, layout.content);
      footer(state);
      tabRoot.addEventListener("tinycat:tab", function (event) { state.active = event.detail.name; footer(state); load(state, event.detail.name); });
      dialog.addEventListener("tinycat:success", function (event) {
        var source = event.target;
        var method = (source.dataset.apiMethod || source.dataset.method || source.getAttribute("method") || "GET").toUpperCase();
        if (method !== "GET") state.changed = true;
      });
      dialog.addEventListener("tinycat:modal-close", function () { T.botDetail.dispose(dialog); if (state.changed) background(); });
      // Hydration normally activates the selected tab; this also covers direct callers.
      dialog.addEventListener("tinycat:modal-open", function () { load(state, initial); });
      return dialog;
    },
    changed: function () { var dialog = owner(), state = dialog && states.get(dialog); if (state) state.changed = true; },
    result: function (source, response, target) {
      var dialog = owner(), state = dialog && states.get(dialog);
      if (!state || !target || !["bot-detail-account", "bot-detail-sources-list", "bot-detail-runs-list"].includes(target.id)) { return false; }
      var method = (source.dataset.apiMethod || source.dataset.method || source.getAttribute("method") || "GET").toUpperCase();
      if (method !== "GET") state.changed = true;
      if (target === state.history && method === "GET") { scopedRuns(state, response, source); return [target]; }
      else if (target === state.sources && method === "GET") { scopedSources(state, response, source); return [target]; }
      else {
        refreshMetadata(state);
        if (target === state.sources || state.sources.dataset.loaded === "true") { load(state, "sources", true); }
        if (state.posts.dataset.loaded === "true") { load(state, "posts", true); }
        if (state.history.dataset.loaded === "true") { load(state, "history", true); }
      }
      return [];
    },
    pagination: pagination,
    dispose: function (root) {
      var state = states.get(root);
      if (!state) { return; }
      [state.status, state.sources, state.posts, state.history].forEach(T.requests.cancel);
      T.filters.dispose(root);
      states.delete(root);
    }
  };
}());

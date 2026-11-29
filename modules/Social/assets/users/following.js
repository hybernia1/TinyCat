import "../../../../Core/Ui/assets/page-load.js";
import "../../../../Core/Ui/assets/runtime/dom.js";
import "../../../../Core/Ui/assets/runtime/api-client.js";
import "../../../../Core/Ui/assets/runtime/request-lifecycle.js";
import "../../../../Core/Ui/assets/runtime/i18n.js";
import "./controller.js";
import "../../../../Core/Ui/assets/component-builders.js";
import "../../../../Core/Ui/assets/form-requests.js";
import "../../../../Core/Ui/assets/toasts.js";
(function () {
  "use strict";
  var TinyCat = window.TinyCat;
  var qs = TinyCat.dom.find;
  var qsa = TinyCat.dom.all;
  var dataSelector = TinyCat.dom.dataSelector;
  var uiText = TinyCat.i18n.label;
  var unwrapResult = TinyCat.api.unwrap;

  async function loadFollowingMore(button) {
    var modal = button ? button.closest(".modal") : null;
    var grid = modal ? qs(".following-modal-grid", modal) : null;
    var url = button ? button.dataset.followingUrl : "";
    if (!button || !grid || !url || button.disabled) return;
    var control = button.closest(".load-more");
    await TinyCat.ui.loadPage({
      button: button, control: control, url: url,
      current: function () { return grid.isConnected && button.dataset.followingUrl === url; },
      append: function (data) { if (data.data.items.length) grid.appendChild(TinyCat.components.render("users/following-profiles", { items: data.data.items })); },
      next: function (next) { button.dataset.followingUrl = next; },
      done: function () { (control || button).remove(); },
      error: function (error) { TinyCat.toasts.show((error.data && error.data.message) || error.message || uiText("requestFailed", "Request failed"), "danger"); }
    });
  }

  function updateFollowResult(form, data) {
    var payload = unwrapResult(data) || {};
    var authorId = payload.author_id ? String(payload.author_id) : (form ? form.dataset.authorId : "");
    TinyCat.socialUsers.follow(form, payload);

    if (authorId) {
      qsa("[data-author-stat='followers']" + dataSelector("data-author-id", authorId)).forEach(function (node) {
        node.textContent = String(payload.followers_count || 0);
      });
    }
  }
  function prepareForms(root) {
    qsa("form[data-follow-form]", root).forEach(function (form) {
      form.dataset.ajaxForm = "";
      form.dataset.apiMethod = form.elements.namedItem("action").value === "unfollow" ? "DELETE" : "PUT";
    });
  }
  TinyCat.socialUsers.hydrate = prepareForms;
  TinyCat.socialUsers.result = function (source, response) {
    if (!source.matches("form[data-follow-form]")) { return false; }
    updateFollowResult(source, response); prepareForms(document); return [];
  };
  TinyCat.socialUsers.following = { init: function () {
    document.addEventListener("click", function (event) {
      var trigger = event.target.closest && event.target.closest("[data-following-more], [data-following-load]");
      if (trigger) { event.preventDefault(); loadFollowingMore(trigger); }
    });
  }, loadMore: loadFollowingMore };
}());

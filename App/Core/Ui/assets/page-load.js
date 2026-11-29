import "./runtime/request-lifecycle.js";
import "./runtime/api-client.js";
import "./component-builders.js";
(function () {
  "use strict";
  var T = window.TinyCat;
  T.ui.loadPage = async function (options) {
    var button = options.button, control = options.control, request = options.request || T.requests.begin(button);
    var state = control && T.dom.find(".load-more-state", control);
    function current() { return request.current() && (!options.current || options.current()); }
    if (button) button.disabled = true;
    if (control) { control.classList.add("is-loading"); control.setAttribute("aria-busy", "true"); }
    if (state) state.hidden = false;
    try {
      var response = await T.api.request(options.url, { method: "GET", signal: request.signal });
      if (!current()) return;
      if (options.append(response) === false) return;
      var page = T.ui.pagination(response);
      if (page.next_url && page.done !== true) options.next(String(page.next_url));
      else options.done();
    } catch (error) {
      if (current() && error.name !== "AbortError") options.error(error);
    } finally {
      if (!options.request) request.finish();
      if (button) button.disabled = false;
      if (control) { control.classList.remove("is-loading"); control.removeAttribute("aria-busy"); }
      if (state) state.hidden = true;
    }
  };
}());

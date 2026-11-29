import "./request-lifecycle.js";
(function () {
  "use strict";
  var requests = window.TinyCat.requests;
  requests.defer = function (owner, delay, callback) {
    var request = requests.begin(owner);
    var timer = window.setTimeout(function () { if (request.current()) callback(request); }, delay);
    request.signal.addEventListener("abort", function () { window.clearTimeout(timer); }, { once: true });
    return request;
  };
}());

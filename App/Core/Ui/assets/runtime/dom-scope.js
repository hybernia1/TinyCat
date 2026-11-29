import "./dom.js";
(function () {
  "use strict";
  var dom = window.TinyCat.dom;
  dom.includingRoot = function (selector, root) {
    root = root || document;
    var nodes = dom.all(selector, root);
    if (root.matches && root.matches(selector)) nodes.unshift(root);
    return nodes;
  };
}());

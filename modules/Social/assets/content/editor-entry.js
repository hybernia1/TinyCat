import "../../../../Core/Ui/assets/runtime/dom-scope.js";
import "../../../../Core/Ui/assets/runtime/modules.js";
import "./editor.js";
import "./media.js";
(function () {
  "use strict";
  var T = window.TinyCat, C = T.publishing.controllers, all = T.dom.includingRoot;
  T.publishing.editing = {
    hydrate: function (root) { all("[data-status-image]", root).forEach(C.media.initStatusImageRoot); C.editor.hydrate(root); },
    dispose: function (root) { C.media.disposeImages(root); var editors = T.dom.includingRoot("[data-status-editor]", root); editors.forEach(C.editor.hideSuggestions); },
    init: function () { document.addEventListener("tinycat:form-reset", function (event) { all("[data-status-editor]", event.target).forEach(C.editor.reset); }); }
  };
  T.modules.register("publishing-editor", T.publishing.editing);
}());

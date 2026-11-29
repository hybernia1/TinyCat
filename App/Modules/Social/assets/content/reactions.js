import "./runtime.js";
(function () {
  "use strict";
  window.TinyCat.publishing.reactionButtons = function (buttons, liked) {
    liked = Boolean(liked);
    buttons.forEach(function (button) {
      button.classList.toggle("is-active", liked);
      if (!button.matches("button")) return;
      button.setAttribute("aria-pressed", String(liked));
      var label = liked ? button.dataset.unlikeLabel : button.dataset.likeLabel;
      if (label) { button.setAttribute("aria-label", label); button.setAttribute("title", label); }
    });
  };
}());

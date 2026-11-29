import "./runtime/dom.js";
window.TinyCat.dom.describedBy = function (element, id, add) {
  var ids = new Set((element.getAttribute("aria-describedby") || "").match(/\S+/g));
  if (add) ids.add(id); else ids.delete(id);
  ids = Array.from(ids).join(" ");
  if (ids) element.setAttribute("aria-describedby", ids);
  else element.removeAttribute("aria-describedby");
};

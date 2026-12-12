"use strict";

const navPoints = document.querySelectorAll("*[nav-point-label]");
const pageNav = document.getElementById("page-nav");
const navSections = {
  "": [
    { label: "Upp!", id: "header" }
  ]
};

navPoints.forEach((point) => {
  const label = point.dataset.navPointLabel;
  const id = point.id;
  const section = point.dataset.navPointSection || "";
  if (!Object.hasOwn(navSections, section)) {
    navSections[section] = [];
  }
  navSections[section].push({ label, id });
});

Object.entries(navSections).forEach(([key, section]) => {
  const parent = document.createElement("section");
  parent.classList.add("content");
  parent.title = key;
  const ul = document.createElement("ul");
  parent.appendChild(ul);
  section.forEach((item) => {
    const li = document.createElement("li");
    const a = document.createElement("a");
    const button = document.createElement("button");
    a.href = `#${item.id}`;
    a.addEventListener("click", () => {
      pageNav.hidePopover();
    });
    button.textContent = item.label;
    button.popoverTargetElement = pageNav;
    button.popoverTargetAction = "hide";
    a.appendChild(button);
    li.appendChild(a);
    ul.appendChild(li);
  });
  pageNav.appendChild(parent);
});

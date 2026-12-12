"use strict";

/* Build page navigation from elements with data-tags */

const navPoints = document.querySelectorAll("*[data-nav-point-label]");
const pageNav = document.getElementById("page-nav");
const navSections = {
  "": [
    { label: "Upp!", element: document.getElementById("header") }
  ]
};

navPoints.forEach((element) => {
  const label = element.dataset.navPointLabel;
  const section = element.dataset.navPointSection || "";
  if (!Object.hasOwn(navSections, section)) {
    navSections[section] = [];
  }
  navSections[section].push({ label, element });
});

const container = document.createElement("section");
container.classList.add("content");

Object.entries(navSections).forEach(([key, section]) => {
  // const parent = document.createElement("section");
  // parent.classList.add("content");
  // parent.dataset.sectionName = key;
  const ul = document.createElement("ul");
  ul.dataset.sectionName = key;
  container.appendChild(ul);
  section.forEach((item) => {
    const li = document.createElement("li");
    const button = document.createElement("button");
    /* If the element is the summary of a details element, open the details */
    /* Also, hide the popover for some browsers */
    button.addEventListener("click", function (e) {
      if (item.element) {
        item.element.scrollIntoView({
          behavior: "smooth",
        });
        if (
          item.element.parent &&
          (item.element.parent.nodeName === "SUMMARY")
        ) {
          item.element.parent.parent.open = true;
        }
      }
      pageNav.hidePopover();
    });
    button.textContent = item.label;
    button.popoverTargetElement = pageNav;
    button.popoverTargetAction = "hide";
    li.appendChild(button);
    ul.appendChild(li);
  });
  pageNav.appendChild(container);
});

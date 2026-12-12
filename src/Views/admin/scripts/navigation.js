"use strict";

/* Build page navigation from elements with data-tags */

const navPoints = document.querySelectorAll("*[data-nav-point-label]");
const pageNav = document.getElementById("page-nav");
const navSections = {
  "": [
    { label: "Upp!", id: "header" }
  ]
};

navPoints.forEach((element) => {
  const label = element.dataset.navPointLabel;
  const id = encodeURIComponent(element.id);
  console.log(id)
  const section = element.dataset.navPointSection || "";
  if (!Object.hasOwn(navSections, section)) {
    navSections[section] = [];
  }
  navSections[section].push({ label, id, element });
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
    console.log(a)
    /* Scroll using JavaScript to prevent location update */
    /* If the element is the summary of a details element, open the details */
    /* Also, hide the popover for some browsers */
    a.addEventListener("click", function (e) {
      e.preventDefault();

      if (item.element) {
        item.element.scrollIntoView({
          behavior: "smooth",
        });
        if (
          item.element.parent &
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
    a.appendChild(button);
    li.appendChild(a);
    ul.appendChild(li);
  });
  pageNav.appendChild(parent);
});

// document.querySelectorAll('a[href^="#"]').forEach(anchor => {
//     anchor.addEventListener('click', function (e) {
//         e.preventDefault();
//
//         const targetId = this.getAttribute('href');
//         const targetElement = document.querySelector(targetId);
//
//         if (targetElement) {
//             targetElement.scrollIntoView({
//                 behavior: 'smooth'
//             });
//           if (targetElement.parent & targetElement.parent.nodeName === "SUMMARY") {
//             targetElement.parent.parent.open = true;
//           }
//         }
//     });
// });

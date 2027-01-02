"use strict";

const ratingSelectors = document.querySelectorAll(".rating-selector");
const ratingPreview = document.querySelector("#rating-preview");
const originalRatingPreviewText = ratingPreview?.textContent;
const ratingSymbols = ["-", "+", "++", "+++", "++++", "+++++"];

ratingSelectors.forEach((selector) => {
  selector.addEventListener("input", function (event) {
    // Get the number input and range input
    const numInput = selector.querySelector("input[type=number]");
    const rangeInput = selector.querySelector("input[type=range]");

    // Update the other input with its value
    if (event.target === numInput) {
      rangeInput.value = numInput.value;
    } else if (event.target === rangeInput) {
      numInput.value = rangeInput.value;
    }

    if (ratingPreview) {
      if (numInput.value === "") {
        ratingPreview.textContent = originalRatingPreviewText;
      } else {
        const rating = Number(numInput.value);
        const step = rating === 0 ? 0 : Math.ceil(rating / 20);
        ratingPreview.textContent = `${rating} / ${ratingSymbols[step] ?? "???"}`;
      }
    }
  });
});

// The variables for throttling and aborting the fetch
let throttleTimeout = null;
let fetchController = null;

const getById = (id) => document.getElementById(id);

const fixedFields = ["ico", "icoId", "nazevStatu", "textovaAdresa"];
const setField = (name, value) => {
  getById(name).value = value || "";
};

// Handle clear search button
getById("clearSearch").addEventListener("click", function () {
  obchodniJmenoInput.value = "";
  resultsDiv.innerHTML = "";
  fixedFields.forEach((name) => setField(name, ""));
  setDefaultDescription();
  getById("sendEmail").checked = false;
  getById("message").style.display = "none";
  obchodniJmenoInput.focus();
  if (throttleTimeout) clearTimeout(throttleTimeout);
  if (fetchController) {
    fetchController.abort();
    fetchController = null;
  }
});

// Autocomplete for "obchodniJmeno"
const obchodniJmenoInput = getById("obchodniJmeno");
const resultsDiv = getById("autocomplete-results");

const THROTTLE_DELAY = 500; // ms

obchodniJmenoInput.addEventListener("input", function () {
  if (throttleTimeout) clearTimeout(throttleTimeout);
  throttleTimeout = setTimeout(() => {
    const query = obchodniJmenoInput.value.trim();
    if (query.length < 3) {
      resultsDiv.innerHTML = "";
      return;
    }
    // Abort previous fetch if running
    if (fetchController) {
      fetchController.abort();
    }
    fetchController = new AbortController();
    fetch(
      "https://ares.gov.cz/ekonomicke-subjekty-v-be/rest/ekonomicke-subjekty/vyhledat",
      {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          obchodniJmeno: query,
          pocet: 5,
          start: 0,
          razeni: [],
        }),
        signal: fetchController.signal,
      }
    )
      .then((res) => res.json())
      .then((data) => {
        if (
          !data.ekonomickeSubjekty ||
          !Array.isArray(data.ekonomickeSubjekty)
        ) {
          resultsDiv.innerHTML = "";
          return;
        }
        resultsDiv.innerHTML = "";
        data.ekonomickeSubjekty.forEach((subjekt) => {
          const div = document.createElement("div");
          div.className = "autocomplete-result";
          const icoValue = subjekt.ico !== undefined ? subjekt.ico : "N/A";
          const icoIdValue =
            subjekt.icoId !== undefined ? subjekt.icoId : "N/A";
          div.innerHTML = `<strong>${subjekt.obchodniJmeno}</strong><br><span>IČO: ${icoValue}</span><br><span>IČO ID: ${icoIdValue}</span>`;
          div.addEventListener("mousedown", function (e) {
            e.preventDefault();
            obchodniJmenoInput.value = subjekt.obchodniJmeno;
            fixedFields.forEach((name) =>
              setField(name, subjekt[name] ?? subjekt.sidlo?.[name])
            );
            resultsDiv.innerHTML = "";
          });
          resultsDiv.appendChild(div);
        });
      })
      .catch((err) => {
        if (err.name === "AbortError") return;
        resultsDiv.innerHTML = "";
      });
  }, THROTTLE_DELAY);
});

// Hide autocomplete on click outside
const autocompleteBlock = document.querySelector(".search-input-wrapper");
document.addEventListener("mousedown", function (e) {
  if (
    autocompleteBlock &&
    !autocompleteBlock.contains(e.target) &&
    !resultsDiv.contains(e.target)
  ) {
    resultsDiv.innerHTML = "";
  }
});

// Form submit logic
const form = getById("mainForm");
const warningDiv = getById("message");

form.addEventListener("submit", function (e) {
  e.preventDefault();
  warningDiv.style.display = "none";

  const formData = new FormData(form);
  const params = new URLSearchParams();
  for (const [key, value] of formData.entries()) {
    params.append(key, value);
  }

  const submitBtn = form.querySelector('button[type="submit"]');
  fetch("index.php", {
    method: "POST",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded",
    },
    body: params.toString(),
  })
    .then((res) => res.json())
    .then((data) => {
      warningDiv.textContent = data.message;
      warningDiv.className = "message " + data.status;
      warningDiv.style.display = "block";
      submitBtn.disabled = true;
    })
    .catch((e) => {
      warningDiv.textContent = "Chyba při odesílání formuláře.";
      warningDiv.className = "message warning";
      warningDiv.style.display = "block";
      console.error(e);
    });
});

// Re-enable submit button when any form field changes
const anythingChangedHandler = function (e) {
  const submitBtn = form.querySelector('button[type="submit"]');
  // Only re-enable if a non-checkbox field changed
  if (e.target.name !== "sendEmail") {
    submitBtn.disabled = false;
    warningDiv.style.display = "none";
  }
  // If only the checkbox changed, do nothing (do not re-enable)
};
Array.from(form.elements).forEach((el) => {
  if (
    el.type === "text" ||
    el.type === "search" ||
    el.type === "email" ||
    el.tagName === "TEXTAREA"
  ) {
    el.addEventListener("input", anythingChangedHandler);
  } else if (
    el.type === "checkbox" ||
    el.type === "radio" ||
    el.tagName === "SELECT"
  ) {
    el.addEventListener("change", anythingChangedHandler);
  }
});

// Markdown preview
const textarea = getById("description");
const preview = getById("markdown-preview");
function updatePreview() {
  const cleaned = textarea.value
    .split("\n")
    .map((line) => line.trim())
    .join("\n");
  preview.innerHTML = marked.parse(cleaned);
}
textarea.addEventListener("input", updatePreview);
updatePreview();

// Set default markdown value for description on page load
window.addEventListener("DOMContentLoaded", function () {
  // Email required only if checkbox checked
  const sendEmailCheckbox = getById("sendEmail");
  const emailInput = getById("email");
  function updateEmailRequired() {
    emailInput.required = sendEmailCheckbox.checked;
  }
  sendEmailCheckbox.addEventListener("change", updateEmailRequired);
  updateEmailRequired();
  setDefaultDescription();
});

function setDefaultDescription() {
  const DEFAULT_MARKDOWN =
    "#### Teď vám začnu vyprávět o své firmě\n### Pak trochu o rodině a koníčcích\n## I nakonec o politice, protože volby";

  getById("description").value = DEFAULT_MARKDOWN;
  updatePreview();
}

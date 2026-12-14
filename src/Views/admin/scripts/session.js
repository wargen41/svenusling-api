"use strict";

const iconDirectory = "https://svenusling.se/assets/kalai-oval-interface-icons/";

const pendingDraftStorageKey = "svenusling:admin:pending-draft";

const showAdminError = (text) => {
  const message = document.createElement("p");
  message.className = "message error";
  message.setAttribute("role", "alert");
  message.textContent = text;
  document.body.prepend(message);
};

const adminPage =
  (location.pathname === "/admin" || location.pathname.startsWith("/admin/")) &&
  location.pathname !== "/admin/login";
if (adminPage) {
  fetch("/admin/session-info", {
    credentials: "same-origin",
    cache: "no-store",
  })
    .then((response) => {
      if (!response.ok) {
        throw new Error("Session status could not be loaded.");
      }
      return response.json();
    })
    .then((session) => {
      if (!session.userId || !Number.isFinite(Number(session.expiresAt))) {
        throw new Error("Session status is incomplete.");
      }

      if (
        typeof session.draftSavedKey === "string" &&
        session.draftSavedKey.startsWith("svenusling:admin:draft:")
      ) {
        try {
          localStorage.removeItem(session.draftSavedKey);
          if (
            sessionStorage.getItem(pendingDraftStorageKey) ===
            session.draftSavedKey
          ) {
            sessionStorage.removeItem(pendingDraftStorageKey);
          }
        } catch (error) {
          showAdminError(
            "Utkastet kunde inte raderas från den här webbläsaren.",
          );
          console.error(
            "Could not clear the saved admin draft after success.",
            error,
          );
        }
      }

      const draftForms = document.querySelectorAll("form[data-autosave-key]");
      draftForms.forEach((form) => {
        const formIdentity = form.dataset.autosaveKey;
        const storageKey = [
          "svenusling:admin:draft",
          encodeURIComponent(session.userId),
          encodeURIComponent(location.pathname),
          encodeURIComponent(formIdentity),
        ].join(":");

        const status = document.createElement("p");
        status.className = "draft-status";
        status.setAttribute("role", "status");
        status.textContent = "";
        form.before(status);

        // let statusText = "Sparat i databasen";
        // const statusIcon = document.createElement("img");
        // const submitButton = form.querySelector("button[type=submit]");
        // if (submitButton) {
        //   statusIcon.classList.add("save-status");
        //   statusIcon.setAttribute("role", "status");
        //   statusIcon.setAttribute("src", iconDirectory + "502556-check-circle.svg");
        //   statusIcon.setAttribute("style", "width: 1em;position: absolute;top: 50%;translate: -0.17em -50%; cursor: help;");
        //   statusIcon.setAttribute("alt", statusText);
        //   statusIcon.setAttribute("title", statusText);
        //   submitButton.appendChild(statusIcon);
        // }

        const controls = () =>
          Array.from(form.elements).filter((control) => {
            const type = (control.type || "").toLowerCase();
            return (
              control.name &&
              !control.disabled &&
              ![
                "hidden",
                "password",
                "file",
                "submit",
                "button",
                "reset",
                "image",
              ].includes(type) &&
              !/(password|secret|token|csrf)/i.test(control.name)
            );
          });

        const saveDraft = () => {
          const fields = controls().map((control) => ({
            name: control.name,
            type: (control.type || "").toLowerCase(),
            value:
              control.tagName === "SELECT" && control.multiple
                ? Array.from(control.selectedOptions).map(
                    (option) => option.value,
                  )
                : control.value,
            checked: ["checkbox", "radio"].includes(
              (control.type || "").toLowerCase(),
            )
              ? control.checked
              : undefined,
          }));
          try {
            localStorage.setItem(
              storageKey,
              JSON.stringify({
                savedAt: Date.now(),
                fields,
              }),
            );
            status.textContent = "Utkast sparat lokalt i den här webbläsaren.";
            // statusText = "Lokala ändringar inte sparade i databasen";
            // if (submitButton) {
            //   statusIcon.setAttribute("src", iconDirectory + "502908-warning.svg");
            //   statusIcon.setAttribute("alt", statusText);
            //   statusIcon.setAttribute("title", statusText);
            // }

            warningButton.hidden = false;
            checkButton.hidden = true;
            discardButton.hidden = false;
          } catch (error) {
            status.textContent =
              "Utkastlagring misslyckades. Spara ändringar innan du lämnar sidan.";
            console.error("Could not save admin form draft.", error);
          }
        };

        const restoreDraft = (draft) => {
          draft.fields.forEach((field) => {
            const matchingControls = controls().filter(
              (control) =>
                control.name === field.name &&
                (control.type || "").toLowerCase() === field.type,
            );
            if (["checkbox", "radio"].includes(field.type)) {
              matchingControls
                .filter((control) => control.value === field.value)
                .forEach((control) => {
                  control.checked = field.checked;
                });
              return;
            }
            if (field.type === "select-multiple") {
              const select = matchingControls[0];
              if (select) {
                Array.from(select.options).forEach((option) => {
                  option.selected = field.value.includes(option.value);
                });
              }
              return;
            }
            if (matchingControls.length) {
              matchingControls[0].value = field.value;
            }
          });
        };

        const checkButton = document.createElement("button");
        const checkIcon = document.createElement("img");
        checkButton.type = "button";
        checkButton.hidden = false;
        checkIcon.setAttribute("src", iconDirectory + "502556-check-circle.svg");
        checkIcon.setAttribute("alt", "Sparat i databasen");
        checkIcon.setAttribute("title", "Sparat i databasen");
        checkButton.appendChild(checkIcon);
        const warningButton = document.createElement("button");
        const warningIcon = document.createElement("img");
        warningButton.type = "button";
        warningButton.hidden = true;
        warningIcon.setAttribute("src", iconDirectory + "502908-warning.svg");
        warningIcon.setAttribute("alt", "Lokala ändringar inte sparade i databasen");
        warningIcon.setAttribute("title", "Lokala ändringar inte sparade i databasen");
        warningButton.appendChild(warningIcon);
        const restoreButton = document.createElement("button");
        const restoreIcon = document.createElement("img");
        restoreButton.type = "button";
        restoreButton.hidden = true;
        restoreIcon.setAttribute("src", iconDirectory + "502700-history.svg");
        restoreIcon.setAttribute("alt", "Läs in lokalt sparade ändringar");
        restoreIcon.setAttribute("title", "Läs in lokalt sparade ändringar");
        restoreButton.appendChild(restoreIcon);
        const discardButton = document.createElement("button");
        const discardIcon = document.createElement("img");
        discardButton.type = "button";
        discardButton.hidden = true;
        discardIcon.setAttribute("src", iconDirectory + "502606-delete-3.svg");
        discardIcon.setAttribute("alt", "Radera lokala ändringar och återställ till databasvärden");
        discardIcon.setAttribute("title", "Radera lokala ändringar och återställ till databasvärden");
        discardButton.appendChild(discardIcon);
        const draftActions = document.createElement("span");
        draftActions.className = "draft-actions";
        let saveTimer;
        let dirty = false;
        // if (form.parentNode.nodeName === "FIELDSET") {
        //   form.parentNode.prepend(draftActions);
        // }
        status.after(draftActions);

        const discardDraft = () => {
          try {
            localStorage.removeItem(storageKey);
            if (sessionStorage.getItem(pendingDraftStorageKey) === storageKey) {
              sessionStorage.removeItem(pendingDraftStorageKey);
            }
            form.reset();
            dirty = false;
            status.textContent = "Lokala ändringar togs bort";
            restoreButton.remove();
            discardButton.hidden = true;
            warningButton.hidden = true;
            checkButton.hidden = false;
          } catch (error) {
            status.textContent =
              "Utkastet kunde inte raderas från den här webbläsaren.";
            console.error("Could not discard admin form draft.", error);
          }
        };

        restoreButton.addEventListener("click", () => {
          try {
            const draft = JSON.parse(localStorage.getItem(storageKey));
            if (!draft || !Array.isArray(draft.fields)) {
              throw new Error("Saved draft is invalid.");
            }
            restoreDraft(draft);
            dirty = true;
            status.textContent = "Utkast återställt.";
            restoreButton.remove();
            discardButton.hidden = false;
            warningButton.hidden = true;
            checkButton.hidden = false;
          } catch (error) {
            status.textContent = "Utkastet kunde inte återställas.";
            console.error("Could not restore admin form draft.", error);
          }
        });
        discardButton.addEventListener("click", discardDraft);
        draftActions.append(restoreButton, discardButton);

        try {
          if (localStorage.getItem(storageKey)) {
            status.textContent = "Ett lokalt utkast finns tillgängligt.";
            restoreButton.hidden = false;
            discardButton.hidden = false;
            warningButton.hidden = true;
            checkButton.hidden = true;
          }
        } catch (error) {
          status.textContent = "Utkastlagring kunde inte användas.";
          showAdminError(
            "Utkastlagring kunde inte användas. Spara ändringar innan du lämnar sidan.",
          );
          console.error("Could not read admin form draft.", error);
          return;
        }

        const queueSave = () => {
          dirty = true;
          window.clearTimeout(saveTimer);
          saveTimer = window.setTimeout(saveDraft, 400);
        };
        form.addEventListener("input", queueSave);
        form.addEventListener("change", queueSave);
        form.addEventListener("submit", () => {
          window.clearTimeout(saveTimer);
          dirty = true;
          saveDraft();
          try {
            sessionStorage.removeItem(pendingDraftStorageKey);
            sessionStorage.setItem(pendingDraftStorageKey, storageKey);
          } catch (error) {
            console.error("Could not preserve the pending admin draft.", error);
          }
          let draftKeyField = form.querySelector(
            'input[name="_admin_draft_key"]',
          );
          if (!draftKeyField) {
            draftKeyField = document.createElement("input");
            draftKeyField.type = "hidden";
            draftKeyField.name = "_admin_draft_key";
            form.append(draftKeyField);
          }
          draftKeyField.value = storageKey;
        });
        window.addEventListener("pagehide", () => {
          window.clearTimeout(saveTimer);
          if (dirty) {
            saveDraft();
          }
        });
      });

      const expiresAt = Number(session.expiresAt) * 1000;
      const warningLeadTime = 5 * 60 * 1000;
      const returnTo = location.pathname + location.search;
      const loginUrl = "/admin/login?return_to=" + encodeURIComponent(returnTo);
      let warning;
      let warningText;
      let loginLink;
      const updateSessionWarning = () => {
        const remaining = expiresAt - Date.now();
        if (remaining > warningLeadTime) {
          return;
        }
        if (!warning) {
          warning = document.createElement("aside");
          warning.className = "message";
          warning.setAttribute("role", "alert");
          warningText = document.createElement("span");
          loginLink = document.createElement("a");
          loginLink.href = loginUrl;
          loginLink.textContent = "Logga in igen";
          warning.append(warningText, document.createTextNode(" "), loginLink);
          document.body.prepend(warning);
        }
        if (remaining <= 0) {
          warningText.textContent =
            "Sessionen har upphört. Dina lokala utkast finns kvar.";
        } else {
          const minutes = Math.max(1, Math.ceil(remaining / 60000));
          warningText.textContent = `Din session upphör om cirka ${minutes} min. Spara arbetet eller logga in igen.`;
        }
      };
      updateSessionWarning();
      window.setInterval(updateSessionWarning, 30000);
    })
    .catch((error) => {
      if (document.querySelectorAll("form[data-autosave-key]").length) {
        document.querySelectorAll("form[data-autosave-key]").forEach((form) => {
          const status = document.createElement("p");
          status.className = "draft-status";
          status.setAttribute("role", "alert");
          status.textContent =
            "Utkastlagring kunde inte starta. Spara ändringar innan du lämnar sidan.";
          form.prepend(status);
        });
      }
      showAdminError(
        "Sessionens sluttid kunde inte hämtas. Utkastlagring eller utgångsvarning kan saknas.",
      );
      console.error("Could not initialize admin session and drafts.", error);
    });
}

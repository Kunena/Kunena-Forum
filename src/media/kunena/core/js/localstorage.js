document.addEventListener("DOMContentLoaded", function () {
    // localStorage throws when the browser blocks site data (private mode, blocked cookies): do nothing then.
    try {
        localStorage.getItem("kunena-storage-test");
    } catch (e) {
        return;
    }

    // Function to clear localStorage based on prefix
    function clearLocalStorageByPrefix(prefix) {
        const keysToRemove = [];
        for (let i = 0; i < localStorage.length; i++) {
            const key = localStorage.key(i);
            if (key.startsWith(prefix)) {
                keysToRemove.push(key);
            }
        }
        keysToRemove.forEach((key) => {
            localStorage.removeItem(key);
        });
    }

    // Check for localStorage clear button and add on click event to it when found
    const clearButton = document.getElementById("clear-kunena-storage-button");

    // Add a click event listener
    if (clearButton) {
        clearButton.addEventListener("click", function () {
            clearLocalStorageByPrefix("kunena-");

            // Say that it is done: nothing on the page changed, the button seemed to do nothing.
            clearButton.classList.add("btn-success");
            clearButton.textContent = Joomla.Text._("COM_KUNENA_CLEARED");
        });
    }

    // Check for URL parameter on page load
    // [URL]?clear-kunena-localstorage=true
    const urlParams = new URLSearchParams(window.location.search);
    const clearStateParam = urlParams.get("clear-kunena-localstorage");

    if (clearStateParam === "true") {
        clearLocalStorageByPrefix("kunena-");
    }

    // Logic for Collapse elements
    // Those of the forum only: the menu of the site template on a phone is one too, and once opened it was open on every page.
    const collapseToggles = document.querySelectorAll(
        '#kunena [data-bs-toggle="collapse"]'
    );
    // Not the box of a poll either: its id is the same in every topic, one closed poll would close them all.
    const ignoredCollapseIds = new Set(["search", "searchoptions", "poll-results", "poll-vote"]);

    collapseToggles.forEach((toggle) => {
        const targetId = toggle.getAttribute("data-bs-target");
        if (!targetId) return;

        const collapseElement = document.querySelector(targetId);
        // Nor the filters of a list: the server opens them for a filtered address, which was shown with its filters hidden.
        if (!collapseElement || ignoredCollapseIds.has(collapseElement.id) || collapseElement.id.startsWith("ktopicsfilter-panel")) {
            return;
        }

        const storageKey = `kunena-collapse-state-${targetId}`;

        const storedState = localStorage.getItem(storageKey);

        if (storedState === "hide") {
            collapseElement.classList.remove("show");
            toggle.setAttribute("aria-expanded", "false");
        } else if (storedState === "show") {
            collapseElement.classList.add("show");
            toggle.setAttribute("aria-expanded", "true");
        }

        collapseElement.addEventListener("shown.bs.collapse", function () {
            localStorage.setItem(storageKey, "show");
        });

        collapseElement.addEventListener("hidden.bs.collapse", function () {
            localStorage.setItem(storageKey, "hide");
        });
    });

    // First, select all alert boxes that are dismissible
    const dismissibleAlerts = document.querySelectorAll(".alert-dismissible");

    dismissibleAlerts.forEach((alertElement) => {
        if (!alertElement.id) return; // Skip if no ID is found

        const alertId = alertElement.id;
        const storageKey = `kunena-alert-dismissed-${alertId}`;

        // 1. On page load, check if the alert was previously dismissed
        if (localStorage.getItem(storageKey) === "true") {
            alertElement.classList.add("d-none");
        }

        // 2. Add event listener to the alert to save its state when closed
        alertElement.addEventListener("closed.bs.alert", function () {
            localStorage.setItem(storageKey, "true");
        });
    });
});

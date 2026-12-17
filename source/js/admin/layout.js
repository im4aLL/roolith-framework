export class Layout {
    constructor() {
        this.init();
    }

    init() {
        this.toggleCompactMode();
        this.toggleDarkMode();
    }

    toggleCompactMode() {
        const toggleButtonEl = document.getElementById(
            "js-layout-header-sidebar-toggle"
        );
        const layoutEl = document.getElementById("js-layout");
        const sidebarNavListEl = document.getElementById("js-sidebar-nav-list");

        toggleButtonEl.addEventListener("click", () => {
            layoutEl.classList.toggle("layout-compact");
            sidebarNavListEl.classList.toggle("sidebar-nav-compact");

            const isCompact = layoutEl.classList.contains("layout-compact");
            toggleButtonEl
                .querySelectorAll("[data-show-when]")
                .forEach((icon) => {
                    icon.classList.toggle(
                        "is-hidden",
                        icon.dataset.showWhen ===
                            (isCompact ? "expanded" : "collapsed")
                    );
                });

            // store the ui state
            this._storeUiState({
                compact: isCompact ? "compact" : "expanded",
            });
        });
    }

    toggleDarkMode() {
        const lightModeIcon = "iconoir-half-moon";
        const darkModeIcon = "iconoir-sun-light";
        const darkModeClass = "theme-dark";
        const lightModeClass = "theme-light";
        const rootEl = document.documentElement;
        const toggleDarkModeEl = document.getElementById("js-toggle-mode");

        if (!toggleDarkModeEl) {
            return;
        }

        const icon = toggleDarkModeEl.querySelector("i");
        const isDarkActive = () =>
            rootEl.classList.contains(darkModeClass) ||
            (!rootEl.classList.contains(lightModeClass) &&
                window.matchMedia("(prefers-color-scheme: dark)").matches);

        const syncIcon = () => {
            if (icon) {
                icon.className = isDarkActive() ? darkModeIcon : lightModeIcon;
            }
        };

        syncIcon();

        toggleDarkModeEl.addEventListener("click", (event) => {
            event.preventDefault();

            const nextTheme = isDarkActive() ? lightModeClass : darkModeClass;
            rootEl.classList.remove(darkModeClass, lightModeClass);
            rootEl.classList.add(nextTheme);

            syncIcon();

            this._storeUiState({
                theme: nextTheme,
            });
        });
    }

    _storeUiState(data) {
        const url = window.ROOLITH_CONFIG.uiStateAjaxUrl;

        $.ajax({
            url,
            method: "POST",
            data,
            dataType: "json",
        });
    }
}

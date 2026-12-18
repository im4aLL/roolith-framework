/**
 * Handles client-side live previewing of admin panel theme presets.
 */
export class ThemePicker {
    /**
     * Initialize theme picker selectors and bind preview event handlers.
     */
    constructor() {
        this.$picker = $("[data-theme-picker]");

        if (this.$picker.length === 0) {
            return;
        }

        this._savedTheme = String(this.$picker.attr("data-active-theme") || "indigo");
        this.$cards = this.$picker.find("[data-theme-card]");
        this.$banner = $("[data-theme-preview-banner]");
        this.$bannerName = $("[data-theme-preview-name]");
        this.$resetButton = $("[data-reset-theme-preview]");

        this._init();
    }

    /**
     * Bind click listeners for theme preview and reset buttons.
     *
     * @returns {void}
     */
    _init() {
        const self = this;

        this.$picker.on("click", "[data-preview-theme]", function () {
            const $button = $(this);
            const themeKey = String($button.attr("data-preview-theme") || "");
            const themeName = String($button.attr("data-preview-theme-name") || themeKey);

            if (themeKey === "") {
                return;
            }

            self._applyPreview(themeKey, themeName);
        });

        this.$resetButton.on("click", function () {
            self._resetPreview();
        });
    }

    /**
     * Apply a theme preset preview to the document and update card/banner state.
     *
     * @param {string} themeKey Theme preset identifier.
     * @param {string} themeName Human-readable theme name.
     * @returns {void}
     */
    _applyPreview(themeKey, themeName) {
        document.documentElement.dataset.adminTheme = themeKey;

        this.$cards.removeClass("theme-picker-card--previewing");
        this._setHidden(this.$cards.find("[data-preview-badge]"), true);

        if (themeKey === this._savedTheme) {
            this._setHidden(this.$banner, true);
            return;
        }

        const $targetCard = this.$cards.filter((_, el) => el.dataset.themeCard === themeKey);
        $targetCard.addClass("theme-picker-card--previewing");
        this._setHidden($targetCard.find("[data-preview-badge]"), false);

        this.$bannerName.text(themeName);
        this._setHidden(this.$banner, false);
    }

    /**
     * Restore the persisted default theme and clear preview indicators.
     *
     * @returns {void}
     */
    _resetPreview() {
        document.documentElement.dataset.adminTheme = this._savedTheme;
        this.$cards.removeClass("theme-picker-card--previewing");
        this._setHidden(this.$cards.find("[data-preview-badge]"), true);
        this._setHidden(this.$banner, true);
    }

    /**
     * Toggle both the `.is-hidden` class and `hidden` attribute on elements.
     *
     * @param {JQuery} $elements Target jQuery element collection.
     * @param {boolean} isHidden Whether elements should be hidden.
     * @returns {void}
     */
    _setHidden($elements, isHidden) {
        if (isHidden) {
            $elements.addClass("is-hidden").attr("hidden", "");
            return;
        }

        $elements.removeClass("is-hidden").removeAttr("hidden");
    }
}

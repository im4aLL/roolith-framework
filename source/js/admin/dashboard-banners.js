/**
 * Handles dismissing and restoring onboarding banners on the admin dashboard.
 */
export class DashboardBanners {
    /**
     * Initialize dashboard banner selectors and event handlers.
     */
    constructor() {
        this.$banners = $("[data-dashboard-banner]");
        this.$dismissButtons = $(".js-dashboard-banner-dismiss");
        this.$restoreButton = $(".js-dashboard-banner-restore");
        this._isSaving = false;

        if (this.$banners.length === 0) {
            return;
        }

        this._init();
    }

    /**
     * Bind click listeners for dismiss and restore actions.
     *
     * @returns {void}
     */
    _init() {
        const self = this;

        $(document).on("click", ".js-dashboard-banner-dismiss", function () {
            self._onDismissClick($(this));
        });

        this.$restoreButton.on("click", function () {
            self._onRestoreClick($(this));
        });
    }

    /**
     * Hide a single banner optimistically and persist its UI state.
     *
     * @param {JQuery} $button Clicked dismiss button.
     * @returns {void}
     */
    _onDismissClick($button) {
        if (this._isSaving || $button.prop("disabled")) {
            return;
        }

        const $banner = $button.closest("[data-dashboard-banner]");
        const bannerKey = String($button.data("banner-key") || "");

        if ($banner.length === 0 || bannerKey === "") {
            return;
        }

        const wasBannerHidden = $banner.hasClass("is-hidden");

        this._setControlsDisabled(true);
        this._setHidden($banner, true);
        this._syncRestoreButton();

        this._persistState({ [bannerKey]: "1" }, () => {
            this._setHidden($banner, wasBannerHidden);
            this._syncRestoreButton();
        });
    }

    /**
     * Restore all hidden banners optimistically and reset their UI states.
     *
     * @param {JQuery} $button Clicked restore button.
     * @returns {void}
     */
    _onRestoreClick($button) {
        if (this._isSaving || $button.prop("disabled")) {
            return;
        }

        const bannerSnapshots = this.$banners.toArray().map((element) => {
            const $element = $(element);

            return {
                $element,
                wasHidden: $element.hasClass("is-hidden"),
            };
        });

        this._setControlsDisabled(true);
        this._setHidden(this.$banners, false);
        this._syncRestoreButton();

        this._persistState(
            {
                hide_welcome_banner: "0",
                hide_steps_banner: "0",
            },
            () => {
                bannerSnapshots.forEach(({ $element, wasHidden }) => {
                    this._setHidden($element, wasHidden);
                });
                this._syncRestoreButton();
            }
        );
    }

    /**
     * Show the restore button when at least one banner is hidden.
     *
     * @returns {void}
     */
    _syncRestoreButton() {
        const hasHiddenBanner = this.$banners.filter(".is-hidden").length > 0;
        this._setHidden(this.$restoreButton, !hasHiddenBanner);
    }

    /**
     * Enable or disable all banner dismiss and restore controls.
     *
     * @param {boolean} isDisabled Whether controls should be disabled.
     * @returns {void}
     */
    _setControlsDisabled(isDisabled) {
        this._isSaving = isDisabled;
        this.$dismissButtons.prop("disabled", isDisabled);
        this.$restoreButton.prop("disabled", isDisabled);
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

    /**
     * Persist UI state flags to the admin UI state endpoint with rollback.
     *
     * @param {Record<string, string>} payload State key/value pairs to persist.
     * @param {() => void} onRollback Callback invoked when persistence fails.
     * @returns {void}
     */
    _persistState(payload, onRollback) {
        const url = window.ROOLITH_CONFIG?.uiStateAjaxUrl;

        if (!url) {
            onRollback();
            this._setControlsDisabled(false);
            return;
        }

        $.ajax({
            url,
            method: "POST",
            data: payload,
            dataType: "json",
            success: (response) => {
                if (response?.status !== "success") {
                    onRollback();
                }
            },
            error: () => {
                onRollback();
            },
            complete: () => {
                this._setControlsDisabled(false);
            },
        });
    }
}

import $ from "jquery";
import { RichTextEditor } from "./rich-text-editor";
import { Post } from "./post";
import { SerializeObject } from "./serialize-object";
import { DeleteItem } from "./delete-item";
import { Repeater } from "./repeater";
import { DeleteFile } from "./delete-file";
import { SiteSettings } from "./site-settings";
import { PasswordToggle } from "./password-toggle";
import { Layout } from "./layout";
import { Event } from "./event";
import { SvgMap } from "./svg-map";
import { GlobalSearch } from "./global-search";
import { DashboardBanners } from "./dashboard-banners";
import { ThemePicker } from "./theme-picker";

window.$ = window.jQuery = $;
window["AppEvent"] = Event;
window["parseTemplate"] = (template, data) => {
    return template.replace(/\{([\w\.]*)\}/g, (match, key) => {
        const keys = key.split(".");
        let v = data[keys.shift()];

        for (const k of keys) {
            v = v?.[k];
        }

        return v !== undefined && v !== null ? v : "";
    });
};

function initRichTextEditor() {
    const editors = $(".form-field--editor");

    if (editors.length > 0) {
        $.each(editors, (index, editor) => {
            const richTextField = $(editor).find(".form__editor");

            new RichTextEditor(richTextField.get(0));
        });
    }
}

$(function () {
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": window.ROOLITH_CONFIG?.csrfToken ?? "",
        },
    });

    new SerializeObject();
    initRichTextEditor();
    new Post();
    new DeleteItem();
    new Repeater();
    new DeleteFile();
    new SiteSettings();
    new PasswordToggle();
    new Layout();
    new SvgMap();
    new GlobalSearch();
    new DashboardBanners();
    new ThemePicker();

    $(document).on("click", "[data-confirm]", function (e) {
        const message = $(this).attr("data-confirm");

        if (message && !window.confirm(message)) {
            e.preventDefault();
        }
    });
});

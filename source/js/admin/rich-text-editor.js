// Import the base block blots
const Block = Quill.import("blots/block");
const BlockEmbed = Quill.import("blots/block/embed");

const YOUTUBE_ID_PATTERN = /^[a-zA-Z0-9_-]+$/;
const YOUTUBE_SHORT_HOSTS = new Set(["youtu.be", "www.youtu.be"]);
const YOUTUBE_NOCOOKIE_HOSTS = new Set([
    "youtube-nocookie.com",
    "www.youtube-nocookie.com",
]);
const YOUTUBE_MAIN_HOSTS = new Set([
    "youtube.com",
    "www.youtube.com",
    "m.youtube.com",
    "music.youtube.com",
]);

const FALLBACK_HIGHLIGHT_LANGUAGE = "plaintext";

const CODE_BLOCK_LANGUAGES = [
    { key: "plain", label: "Plain" },
    { key: "bash", label: "Bash" },
    { key: "cpp", label: "C++" },
    { key: "cs", label: "C#" },
    { key: "css", label: "CSS" },
    { key: "diff", label: "Diff" },
    { key: "go", label: "Go" },
    { key: "xml", label: "HTML/XML" },
    { key: "java", label: "Java" },
    { key: "javascript", label: "JavaScript" },
    { key: "json", label: "JSON" },
    { key: "markdown", label: "Markdown" },
    { key: "mermaid", label: "Mermaid" },
    { key: "php", label: "PHP" },
    { key: "python", label: "Python" },
    { key: "ruby", label: "Ruby" },
    { key: "rust", label: "Rust" },
    { key: "scss", label: "SCSS" },
    { key: "sql", label: "SQL" },
    { key: "typescript", label: "TypeScript" },
];

/**
 * Resolve a highlight.js language key, falling back to plaintext when unsupported.
 *
 * @param {object} hljs Highlight.js instance.
 * @param {string} language Requested language key.
 * @returns {string} Supported language key or fallback.
 */
function resolveHighlightLanguage(hljs, language) {
    if (typeof hljs.getLanguage !== "function") {
        return language;
    }

    if (typeof language === "string" && hljs.getLanguage(language)) {
        return language;
    }

    return FALLBACK_HIGHLIGHT_LANGUAGE;
}

/**
 * Wrap highlight.js so unsupported code-block languages fall back to plaintext.
 *
 * @param {object|null|undefined} hljs Highlight.js instance.
 * @returns {object|null|undefined} Wrapped highlighter or original falsy value.
 */
function createSafeHighlighter(hljs) {
    if (!hljs) {
        return hljs;
    }

    return Object.assign(Object.create(hljs), {
        /**
         * Highlight source text while guarding against unregistered languages.
         *
         * @param {string} textOrLang Source text (v11+) or language key (legacy).
         * @param {object|string} optionsOrText Highlight options (v11+) or source text (legacy).
         * @param {...*} rest Additional legacy highlight.js arguments.
         * @returns {object} Highlight.js result object.
         */
        highlight(textOrLang, optionsOrText, ...rest) {
            if (optionsOrText && typeof optionsOrText === "object") {
                const language = resolveHighlightLanguage(hljs, optionsOrText.language);

                return hljs.highlight(textOrLang, {
                    ...optionsOrText,
                    language,
                });
            }

            const language = resolveHighlightLanguage(hljs, textOrLang);

            return hljs.highlight(language, optionsOrText, ...rest);
        },
    });
}

/**
 * Parse a YouTube URL into a canonical embed URL, or return null if invalid.
 *
 * @param {string} rawUrl User-supplied YouTube URL.
 * @returns {string|null} Canonical YouTube embed URL or null.
 */
function extractYouTubeEmbedUrl(rawUrl) {
    if (typeof rawUrl !== "string") {
        return null;
    }

    const trimmed = rawUrl.trim();

    if (!trimmed) {
        return null;
    }

    const withProtocol = /^https?:\/\//i.test(trimmed)
        ? trimmed
        : `https://${trimmed}`;

    let parsed;

    try {
        parsed = new URL(withProtocol);
    } catch {
        return null;
    }

    if (parsed.protocol !== "http:" && parsed.protocol !== "https:") {
        return null;
    }

    const host = parsed.hostname.toLowerCase();
    const pathSegments = parsed.pathname.split("/").filter(Boolean);
    let videoId = null;
    let embedHost = "www.youtube.com";

    if (YOUTUBE_SHORT_HOSTS.has(host)) {
        videoId = pathSegments[0] ?? null;
    } else if (YOUTUBE_NOCOOKIE_HOSTS.has(host)) {
        if (pathSegments[0] === "embed") {
            videoId = pathSegments[1] ?? null;
            embedHost = "www.youtube-nocookie.com";
        }
    } else if (YOUTUBE_MAIN_HOSTS.has(host)) {
        if (pathSegments[0] === "watch") {
            videoId = parsed.searchParams.get("v");
        } else if (
            pathSegments[0] === "embed" ||
            pathSegments[0] === "shorts" ||
            pathSegments[0] === "live"
        ) {
            videoId = pathSegments[1] ?? null;
        }
    }

    if (!videoId || !YOUTUBE_ID_PATTERN.test(videoId)) {
        return null;
    }

    return `https://${embedHost}/embed/${videoId}`;
}

// Create custom block class using <div>
class DivBlock extends Block {
    static blotName = "block"; // must override the default block
    static tagName = "div"; // use <div> instead of <p>
    static className = null; // optional: remove any default class
}

/**
 * Custom Quill block embed blot for YouTube iframes.
 */
class YouTubeEmbed extends BlockEmbed {
    static blotName = "youtube";
    static tagName = "iframe";
    static className = "ql-youtube";

    /**
     * Create a YouTube iframe DOM node for the given URL.
     *
     * @param {string} value YouTube embed or watch URL.
     * @returns {HTMLIFrameElement} Configured iframe element.
     */
    static create(value) {
        const node = super.create();
        const embedUrl = extractYouTubeEmbedUrl(value);

        node.setAttribute("frameborder", "0");
        node.setAttribute(
            "allow",
            "accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
        );
        node.setAttribute("referrerpolicy", "strict-origin-when-cross-origin");
        node.setAttribute("allowfullscreen", "true");

        if (embedUrl) {
            node.setAttribute("src", embedUrl);
        }

        return node;
    }

    /**
     * Read the embed URL from an existing YouTube iframe DOM node.
     *
     * @param {HTMLIFrameElement} domNode Existing iframe element.
     * @returns {string|null} Iframe src attribute.
     */
    static value(domNode) {
        return domNode.getAttribute("src");
    }
}

// Register the custom blots
Quill.register(DivBlock, true);
Quill.register(YouTubeEmbed);

const CODE_BLOCK_ICON =
    '<svg viewBox="0 0 18 18"><rect class="ql-stroke" height="12" rx="1.5" width="14" x="2" y="3"/><polyline class="ql-even ql-stroke" points="6.5 7 4.5 9 6.5 11"/><polyline class="ql-even ql-stroke" points="11.5 7 13.5 9 11.5 11"/><line class="ql-stroke" x1="9.5" x2="8.5" y1="6.5" y2="11.5"/></svg>';

/**
 * Register a distinct toolbar SVG icon for code-block when Quill UI icons are available.
 *
 * @param {object|null|undefined} icons Quill UI icons registry.
 * @returns {boolean} True when the icon was registered.
 */
export function registerCodeBlockIcon(icons = Quill.import("ui/icons")) {
    if (!icons || typeof icons !== "object") {
        return false;
    }

    icons["code-block"] = CODE_BLOCK_ICON;

    return true;
}

registerCodeBlockIcon();

export class RichTextEditor {
    constructor(editorElement) {
        if (!editorElement) {
            throw new Error("editorElement is required");
        }

        this.editor = null;
        this.editorElement = editorElement;
        this.init();
    }

    /**
     * Initialize the Quill editor instance, value sync, and toolbar handlers.
     */
    init() {
        this.initQuill();
        this.addValueToQuill();
        this.watchForChanges();
        this.imageUploadHandler();
        this.registerImageUrlToolbar();
        this.registerYouTubeToolbar();
        this.registerCodeToolbarLabels();
    }

    /**
     * Return the Quill Snow toolbar configuration matrix.
     *
     * @returns {Array<*>} Quill toolbar control groups.
     */
    getToolbar() {
        return [
            ["bold", "italic", "underline", "strike", "code"], // toggled buttons
            ["blockquote", "code-block"],
            ["link", "image", "image-url", "video", "youtube", "formula"],

            [{ header: 1 }, { header: 2 }], // custom button values
            [{ list: "ordered" }, { list: "bullet" }, { list: "check" }],
            [{ script: "sub" }, { script: "super" }], // superscript/subscript
            [{ indent: "-1" }, { indent: "+1" }], // outdent/indent
            [{ direction: "rtl" }], // text direction

            [{ size: ["small", false, "large", "huge"] }], // custom dropdown
            [{ header: [1, 2, 3, 4, 5, 6, false] }],

            [{ color: [] }, { background: [] }], // dropdown with defaults from theme
            [{ align: [] }],

            ["clean"], // remove formatting button
        ];
    }

    /**
     * Instantiate Quill with syntax highlighting, keyboard bindings, and toolbar options.
     */
    initQuill() {
        const toolbarOptions = this.getToolbar();

        this.editor = new Quill(this.editorElement, {
            modules: {
                keyboard: {
                    bindings: {
                        inlineCode: {
                            key: "e",
                            shortKey: true,
                            /**
                             * Toggle inline code formatting on the current selection.
                             *
                             * @param {object} range Current Quill selection range.
                             * @param {object} context Quill keyboard context.
                             * @returns {boolean} False to prevent default browser shortcut behavior.
                             */
                            handler(range, context) {
                                this.quill.format(
                                    "code",
                                    !context.format.code,
                                    Quill.sources.USER
                                );

                                return false;
                            },
                        },
                    },
                },
                syntax: {
                    hljs: createSafeHighlighter(window.hljs),
                    languages: CODE_BLOCK_LANGUAGES,
                },
                toolbar: {
                    container: toolbarOptions,
                },
            },
            placeholder: "Type here...",
            theme: "snow",
        });
    }

    _getValueElement() {
        return $(this.editorElement)
            .closest(".form-field")
            .find(".form__editor-value");
    }

    watchForChanges() {
        this.editor.on("text-change", () => {
            const html = this.editor.getSemanticHTML();
            const valueInputElement = this._getValueElement();

            valueInputElement.html(html);
        });
    }

    imageUploadHandler() {
        this.editor.getModule("toolbar").addHandler("image", () => {
            this._selectLocalImage();
        });
    }

    _selectLocalImage() {
        const input = document.createElement("input");
        input.setAttribute("type", "file");
        input.click();

        // Listen upload local image and save to server
        input.onchange = () => {
            const file = input.files[0];

            // file type is only image.
            if (/^image\//.test(file.type)) {
                this._saveToServer(file);
            } else {
                console.warn("You could only upload images.");
            }
        };
    }

    _saveToServer(file) {
        const fd = new FormData();
        fd.append("image", file);

        const xhr = new XMLHttpRequest();
        xhr.open("POST", "/admin/pages/file/upload", true);
        xhr.setRequestHeader("X-CSRF-TOKEN", window.ROOLITH_CONFIG?.csrfToken ?? "");
        xhr.setRequestHeader("X-Requested-With", "XMLHttpRequest");
        xhr.onload = () => {
            if (xhr.status === 200) {
                this._insertToEditor(xhr.response);
            }
        };
        xhr.send(fd);
    }

    _insertToEditor(url) {
        const range = this.editor.getSelection();
        this.editor.insertEmbed(range.index, "image", url);
    }

    addValueToQuill() {
        const value = this._getValueElement().html();

        if (!value) {
            return;
        }

        const delta = this.editor.clipboard.convert({ html: value });

        this.editor.setContents(delta, "silent");
    }

    registerImageUrlToolbar() {
        const imageUrlButton = document.querySelector(".ql-image-url");

        imageUrlButton.addEventListener("click", () => {
            const range = this.editor.getSelection();
            const value = prompt("What is the image URL");

            this.editor.insertEmbed(
                range.index,
                "image",
                value,
                Quill.sources.USER
            );
        });
    }

    /**
     * Bind the custom YouTube toolbar button to insert a YouTube iframe embed.
     */
    registerYouTubeToolbar() {
        const toolbar = this.editor.getModule("toolbar");

        if (!toolbar) {
            return;
        }

        const youtubeButton = toolbar.container?.querySelector(".ql-youtube");

        if (youtubeButton) {
            youtubeButton.setAttribute("title", "Embed YouTube video");
            youtubeButton.setAttribute("aria-label", "Embed YouTube video");
        }

        toolbar.addHandler("youtube", () => {
            const rawUrl = prompt("What is the YouTube URL?");

            if (!rawUrl) {
                return;
            }

            const embedUrl = extractYouTubeEmbedUrl(rawUrl);

            if (!embedUrl) {
                alert("Please enter a valid YouTube URL.");
                return;
            }

            const range = this.editor.getSelection(true);
            const index = range ? range.index : this.editor.getLength();

            this.editor.insertEmbed(index, "youtube", embedUrl, Quill.sources.USER);
            this.editor.setSelection(index + 1, Quill.sources.SILENT);
        });
    }

    /**
     * Add accessible labels to the inline code and code-block toolbar buttons.
     */
    registerCodeToolbarLabels() {
        const toolbar = this.editor.getModule("toolbar");

        if (!toolbar?.container) {
            return;
        }

        const buttonLabels = [
            [".ql-code", "Inline code"],
            [".ql-code-block", "Code block"],
        ];

        for (const [selector, label] of buttonLabels) {
            const button = toolbar.container.querySelector(selector);

            if (button) {
                button.setAttribute("title", label);
                button.setAttribute("aria-label", label);
            }
        }
    }
}

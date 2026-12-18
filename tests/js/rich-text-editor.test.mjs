import assert from "node:assert/strict";
import test, { afterEach } from "node:test";

const MODULE_PATH = "../../source/js/admin/rich-text-editor.js";
const DEFAULT_CODE_ICON =
    '<svg viewbox="0 0 18 18"><polyline class="ql-even ql-stroke" points="5 7 3 9 5 11"/></svg>';

const originalQuill = globalThis.Quill;
const originalWindow = globalThis.window;

afterEach(() => {
    if (originalQuill === undefined) {
        delete globalThis.Quill;
    } else {
        globalThis.Quill = originalQuill;
    }

    if (originalWindow === undefined) {
        delete globalThis.window;
    } else {
        globalThis.window = originalWindow;
    }
});

/**
 * Create a minimal Quill global mock with configurable import behavior.
 *
 * @param {object|null} icons Optional mock UI icons registry.
 * @returns {{ QuillMock: Function, registeredBlots: Array<*> }} Mock Quill constructor and registered blots.
 */
function createQuillMock(icons) {
    const registeredBlots = [];

    /**
     * Minimal Parchment base blot stub for subclassing in tests.
     */
    class BaseBlot {}

    /**
     * Minimal Quill constructor mock capturing options for assertions.
     */
    function QuillMock(element, options) {
        this.element = element;
        this.options = options;
    }

    QuillMock.sources = { USER: "user", SILENT: "silent" };
    QuillMock.import = (name) => {
        if (name === "ui/icons") {
            return icons;
        }

        if (name === "blots/block" || name === "blots/block/embed") {
            return BaseBlot;
        }

        return null;
    };
    QuillMock.register = (blot) => {
        registeredBlots.push(blot);
    };

    return { QuillMock, registeredBlots };
}

test("loads safely with admin-header null Quill stub (DivBlock and YouTubeEmbed extends null)", async () => {
    globalThis.Quill = {
        import: () => null,
        register: () => null,
    };

    const mod = await import(`${MODULE_PATH}?case=null-stub`);

    assert.equal(typeof mod.RichTextEditor, "function");
    assert.equal(mod.registerCodeBlockIcon(null), false);
    assert.equal(mod.registerCodeBlockIcon(false), false);
});

test("registers distinct code-block icon and exposes inline code in toolbar", async () => {
    const mockIcons = {
        code: DEFAULT_CODE_ICON,
        "code-block": DEFAULT_CODE_ICON,
    };
    const { QuillMock, registeredBlots } = createQuillMock(mockIcons);

    globalThis.Quill = QuillMock;

    const { RichTextEditor, registerCodeBlockIcon } = await import(
        `${MODULE_PATH}?case=mock-icons`
    );

    assert.equal(registeredBlots.length, 2);
    assert.notEqual(mockIcons["code-block"], mockIcons.code);
    assert.match(mockIcons["code-block"], /<svg\b/);
    assert.match(mockIcons["code-block"], /ql-stroke/);

    const freshIcons = { code: DEFAULT_CODE_ICON };
    assert.equal(registerCodeBlockIcon(freshIcons), true);
    assert.equal(freshIcons["code-block"], mockIcons["code-block"]);

    const toolbar = RichTextEditor.prototype.getToolbar();
    assert.ok(toolbar[0].includes("code"));
    assert.ok(toolbar[1].includes("code-block"));
});

test("registerCodeToolbarLabels sets title and aria-label scoped to toolbar.container", async () => {
    const mockIcons = { code: DEFAULT_CODE_ICON, "code-block": DEFAULT_CODE_ICON };
    const { QuillMock } = createQuillMock(mockIcons);
    globalThis.Quill = QuillMock;

    const { RichTextEditor } = await import(`${MODULE_PATH}?case=labels`);

    /**
     * Create a minimal DOM button stub tracking attributes.
     *
     * @returns {{ setAttribute: Function, getAttribute: Function }} Button attribute stub.
     */
    const makeButton = () => {
        const attrs = new Map();
        return {
            setAttribute: (k, v) => attrs.set(k, v),
            getAttribute: (k) => attrs.get(k),
        };
    };

    const codeBtn = makeButton();
    const codeBlockBtn = makeButton();
    const mockEditor = {
        editor: {
            getModule: (name) =>
                name === "toolbar"
                    ? {
                          container: {
                              querySelector: (selector) => {
                                  if (selector === ".ql-code") {
                                      return codeBtn;
                                  }
                                  if (selector === ".ql-code-block") {
                                      return codeBlockBtn;
                                  }
                                  return null;
                              },
                          },
                      }
                    : null,
        },
    };

    RichTextEditor.prototype.registerCodeToolbarLabels.call(mockEditor);

    assert.equal(codeBtn.getAttribute("title"), "Inline code");
    assert.equal(codeBtn.getAttribute("aria-label"), "Inline code");
    assert.equal(codeBlockBtn.getAttribute("title"), "Code block");
    assert.equal(codeBlockBtn.getAttribute("aria-label"), "Code block");

    RichTextEditor.prototype.registerCodeToolbarLabels.call({
        editor: { getModule: () => null },
    });
});

test("initQuill configures Cmd/Ctrl+E inlineCode keyboard binding returning false", async () => {
    const mockIcons = { code: DEFAULT_CODE_ICON, "code-block": DEFAULT_CODE_ICON };
    const { QuillMock } = createQuillMock(mockIcons);
    globalThis.Quill = QuillMock;
    globalThis.window = { hljs: null };

    const { RichTextEditor } = await import(`${MODULE_PATH}?case=keyboard`);

    const contextObj = {
        editorElement: {},
        editor: null,
        getToolbar: RichTextEditor.prototype.getToolbar,
    };

    RichTextEditor.prototype.initQuill.call(contextObj);

    const binding = contextObj.editor.options.modules.keyboard.bindings.inlineCode;
    assert.equal(binding.key, "e");
    assert.equal(binding.shortKey, true);

    const formatCalls = [];
    const quillStub = {
        format: (...args) => formatCalls.push(args),
    };

    assert.equal(
        binding.handler.call(
            { quill: quillStub },
            { index: 0, length: 4 },
            { format: { code: false } }
        ),
        false
    );
    assert.equal(
        binding.handler.call(
            { quill: quillStub },
            { index: 0, length: 4 },
            { format: { code: true } }
        ),
        false
    );
    assert.equal(
        binding.handler.call(
            { quill: quillStub },
            { index: 0, length: 4 },
            { format: {} }
        ),
        false
    );

    assert.deepEqual(formatCalls, [
        ["code", true, "user"],
        ["code", false, "user"],
        ["code", true, "user"],
    ]);
});

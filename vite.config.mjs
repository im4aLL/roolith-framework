import { existsSync } from "node:fs";
import path from "node:path";
import { defineConfig, loadEnv } from "vite";

const adminJsEntry = "source/js/admin/admin.js";
const adminScssEntry = "source/scss/admin/admin.scss";

const input = {
    app: "source/js/app.js",
    style: "source/scss/app.scss",
};

if (existsSync(adminJsEntry)) {
    input.admin = adminJsEntry;
}

if (existsSync(adminScssEntry)) {
    input.adminStyle = adminScssEntry;
}

export default defineConfig(({ mode }) => {
    const isProd = mode === "production";
    const env = loadEnv(mode, process.cwd(), "");
    const serverUrl = (env.APP_URL || "http://localhost:8080").replace(/\/+$/, "");

    return {
        plugins: [
            {
                name: "php-full-reload",
                configureServer(server) {
                    server.watcher.on("change", (file) => {
                        if (file.endsWith(".php")) {
                            server.ws.send({ type: "full-reload" });
                        }
                    });
                },
            },
        ],
        server: {
            port: 5173,
            cors: true,
            proxy: {
                "^/(?!@vite|@id|@fs|node_modules|source|__open-in-editor).*$": {
                    target: serverUrl,
                    changeOrigin: true,
                },
            },
            watch: {
                ignored: ["**/vendor/**", "**/node_modules/**"],
            },
        },
        css: {
            postcss: "./postcss.config.cjs",
        },
        publicDir: false,
        build: {
            outDir: "assets/build",
            emptyOutDir: true,
            assetsDir: "",
            manifest: isProd ? true : false,
            rollupOptions: {
                input,
                output: {
                    entryFileNames: isProd ? "js/[name]-[hash].js" : "js/[name].js",
                    chunkFileNames: isProd ? "js/[name]-[hash].js" : "js/[name].js",
                    assetFileNames: (assetInfo) => {
                        const originalNames = assetInfo.originalFileNames ?? [];
                        const names = originalNames.length > 0 ? originalNames : (assetInfo.names ?? []);
                        const isCss = names.some((name) => /\.(css|scss|sass|less|styl|stylus|pcss|postcss)$/.test(name));

                        if (!isCss) {
                            return isProd ? "media/[name]-[hash].[ext]" : "media/[name].[ext]";
                        }

                        const originalName = originalNames[0] ?? names[0] ?? "style.css";
                        const base = path.basename(originalName, path.extname(originalName));

                        return isProd ? `css/${base}-[hash].css` : `css/${base}.css`;
                    },
                },
            },
        },
    };
});

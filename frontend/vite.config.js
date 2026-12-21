import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";

export default defineConfig({
  plugins: [react()],
  server: {
    // Used only by "npm run dev" on your laptop, never on staging or production.
    proxy: {
      "/api": {
        target: "http://localhost:8080",
        changeOrigin: true,
        rewrite: (path) => path.replace(/^\/api/, "/it304-3e-melon-jhomar-sohn/api"),
      },
    },
  },
});

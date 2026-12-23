import { defineConfig } from 'vite';
import preact from '@preact/preset-vite';

// Sestavení do public/assets/: vstupy mají stálé názvy (admin.js, admin.css), stránky je načítají s ?v=APP_VERSION.
export default defineConfig({
  root: 'web',
  base: './',
  publicDir: 'static',   // web/static → public/assets (zvuky, ikony)
  plugins: [preact()],
  build: {
    outDir: '../public/assets',
    emptyOutDir: true,
    target: 'es2020',
    sourcemap: false,
    assetsInlineLimit: 0,   // CSP: žádná data: URL (písma)
    manifest: true,   // public/assets/.vite/manifest.json – Page.php podle něj načte CSS a sdílené části vstupu
    rollupOptions: {
      input: { admin: 'web/admin/main.tsx', reg: 'web/reg/main.tsx', timing: 'web/timing/main.tsx', web: 'web/web/main.tsx', board: 'web/board/main.tsx' },
      output: { entryFileNames: '[name].js', chunkFileNames: 'c-[name]-[hash].js', assetFileNames: '[name][extname]' },
    },
  },
});

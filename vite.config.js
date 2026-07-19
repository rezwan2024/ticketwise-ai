import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import { resolve } from 'path';

export default defineConfig({
  plugins: [vue()],

  build: {
    outDir: 'dist',
    emptyOutDir: true,
    rollupOptions: {
      input: resolve(__dirname, 'resources/js/main.js'),
      output: {
        // IIFE format wraps the entire bundle in (function(){...})()
        // This scopes all variables (const/let) to the function, preventing
        // conflicts with WordPress's global 'wp', 'jQuery', etc.
        format: 'iife',
        name: 'TicketWiseAI',
        entryFileNames: 'main.js',
        chunkFileNames: '[name]-[hash].js',
        assetFileNames: '[name].[ext]',
      },
    },
  },

  resolve: {
    alias: {
      '@': resolve(__dirname, 'resources/js'),
    },
  },
});

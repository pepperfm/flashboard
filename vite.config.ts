import { resolve } from 'node:path';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import ui from '@nuxt/ui/vite';

export default defineConfig({
  base: '/vendor/flashboard/build/',
  plugins: [
    laravel({
      input: ['resources/js/flashboard.ts'],
      refresh: true,
    }),
    vue(),
    ui({
      icon: {
        clientBundle: {
          scan: { globInclude: ['resources/js/**/*.{vue,ts}', 'src/**/*.php'] },
        },
      },
    }),
  ],
  resolve: {
    alias: {
      '@': resolve(import.meta.dirname, 'resources/js'),
      '@css': resolve(import.meta.dirname, 'resources/css'),
    },
  },
});

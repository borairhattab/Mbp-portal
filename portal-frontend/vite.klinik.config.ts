import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

/**
 * Klinikportalen (Strömstad) byggs separat från personalportalen så att personalportalens bygge aldrig påverkas.
 * Sidan läggs på servern som public_html/klinik/index.html (dist-klinik/klinik.html) och delar /portal/assets/ med personalportalen
 * (alla filnamn har hash och laddas upp additivt).
 */
export default defineConfig({
  plugins: [react()],
  base: '/portal/',
  publicDir: false,
  build: {
    outDir: 'dist-klinik',
    emptyOutDir: true,
    sourcemap: false,
    rollupOptions: { input: 'klinik.html' },
  },
  server: { port: 5174 },
})

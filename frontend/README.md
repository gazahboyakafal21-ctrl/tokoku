# React + Vite

This template provides a minimal setup to get React working in Vite with HMR and some ESLint rules.

Currently, two official plugins are available:

- [@vitejs/plugin-react](https://github.com/vitejs/vite-plugin-react/blob/main/packages/plugin-react) uses [Oxc](https://oxc.rs)
- [@vitejs/plugin-react-swc](https://github.com/vitejs/vite-plugin-react/blob/main/packages/plugin-react-swc) uses [SWC](https://swc.rs/)

## React Compiler

The React Compiler is not enabled on this template because of its impact on dev & build performances. To add it, see [this documentation](https://react.dev/learn/react-compiler/installation).

## Expanding the ESLint configuration

If you are developing a production application, we recommend using TypeScript with type-aware lint rules enabled. Check out the [TS template](https://github.com/vitejs/vite/tree/main/packages/create-vite/template-react-ts) for information on how to integrate TypeScript and [`typescript-eslint`](https://typescript-eslint.io) in your project.

## Production di `public_html`

Frontend production dibangun ke `backend/public/marketplace` dengan URL aset root-relative (`base: '/'`) sehingga dapat diekstrak langsung ke root `public_html` maupun disajikan oleh backend EthioDeploy.

1. Pastikan `.env.production` mengatur `VITE_API_BASE_URL` ke URL API production yang berakhiran `/api` (contoh: `https://tokoku-mci8.ethiodeploy.app/api`).
2. Dari folder `frontend`, jalankan `npm run build`. Vite menaruh hasil build di `backend/public/marketplace`.
3. Buat ZIP (`frontend/tokoku-frontend-production.zip`) dari **isi** folder `backend/public/marketplace`, termasuk file tersembunyi `.htaccess`.
4. Unggah ZIP lalu ekstrak langsung ke root `public_html` (`index.html` harus berada langsung di `public_html`, bukan di subfolder).
5. Pastikan `FRONTEND_URL` pada backend sama persis dengan origin website frontend, termasuk protokol dan subdomain, agar CORS mengizinkan permintaan API.

Aturan `.htaccess` pada paket mengirim rute SPA ke `index.html` tanpa menangkap file aset statis (`.js`, `.css`, gambar), sementara backend EthioDeploy tetap melayani `/assets/*`, `/storage/*`, dan rute API.

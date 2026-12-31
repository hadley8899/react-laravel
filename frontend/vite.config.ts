import {defineConfig} from 'vite'
import react from '@vitejs/plugin-react'

// https://vite.dev/config/
export default defineConfig({
    plugins: [react()],
    // Fixed, as the API only accepts requests from FRONTEND_URL.
    server: {port: 5188, strictPort: true},
})

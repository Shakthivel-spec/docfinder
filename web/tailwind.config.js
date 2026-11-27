/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './resources/**/*.blade.php',
        './resources/**/*.js',
        './app/Enums/**/*.php', // badge colour names live in enums
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
    ],
    // Badge colours are produced dynamically from enum->badge(); keep those classes.
    safelist: [
        { pattern: /^(bg|text|ring|border)-(slate|amber|sky|violet|teal|emerald|orange|rose)-(50|100|200|600|700|800)$/ },
    ],
    theme: {
        extend: {
            // Short windows (laptops at 125-150% display scaling are ~1280x590 CSS px): use `short:` to tighten layouts.
            screens: { short: { raw: '(max-height: 720px)' } },
            fontFamily: {
                // Poppins everywhere (self-hosted, see resources/css/app.css).
                sans: ['Poppins', 'ui-sans-serif', 'system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'sans-serif'],
                serif: ['Poppins', 'ui-sans-serif', 'system-ui', 'sans-serif'],
            },
            // Nothing below 12px; a real step between page and section titles.
            fontSize: {
                caption: ['0.75rem', { lineHeight: '1rem' }],
                body: ['0.875rem', { lineHeight: '1.35rem' }],
                section: ['1rem', { lineHeight: '1.5rem' }],
                page: ['1.5rem', { lineHeight: '2rem', letterSpacing: '-0.01em' }],
            },
            colors: {
                // Teal. Buttons use 700 (#0b7f76): white on it is about 5:1.
                brand: {
                    50: '#effaf8',
                    100: '#d6f2ee',
                    200: '#aee6de',
                    300: '#78d3c8',
                    400: '#3fbaad',
                    500: '#1da596',
                    600: '#0f9488',
                    700: '#0b7f76',
                    800: '#0a6862',
                    900: '#0a524e',
                },
                // Deep navy ink, a dark teal for the footer, cool white/teal surfaces.
                navy: { DEFAULT: '#10263f', 800: '#1a3a5a', 900: '#0b1b2e' },
                deep: '#0c3b3d',
                paper: '#f5fbfa',
                sand: '#eaf4f3',
                tint: '#eef7f6',
                line: '#dce9e8',
                ink: {
                    DEFAULT: '#10263f',
                    soft: '#41566b',
                    muted: '#5b6f83',
                },
                // Pastel accents for icon tiles.
                clay: {
                    sky: '#e3f1fb',
                    pink: '#fde8ef',
                    peach: '#fdeede',
                    mint: '#ddf5ee',
                    lilac: '#ece9fb',
                },
            },
            borderRadius: {
                DEFAULT: '10px',
                md: '12px',
                lg: '16px',
                xl: '20px',
                '2xl': '24px',
                '3xl': '32px',
                '4xl': '40px',
            },
            boxShadow: {
                // Clean, light depth: a hairline plus a soft cool shadow. (Names kept from the earlier look so every page follows.)
                clay: '0 1px 2px rgba(16,38,63,.05), 0 10px 28px -14px rgba(16,38,63,.18)',
                'clay-btn': '0 8px 18px -8px rgba(11,127,118,.55)',
                glass: '0 1px 2px rgba(16,38,63,.05), 0 14px 36px -16px rgba(16,38,63,.2)',
                card: '0 1px 2px rgba(16,38,63,.05), 0 8px 24px -14px rgba(16,38,63,.16)',
                lift: '0 2px 4px rgba(16,38,63,.06), 0 18px 36px -16px rgba(16,38,63,.28)',
            },
            keyframes: {
                float: { '0%,100%': { transform: 'translateY(0)' }, '50%': { transform: 'translateY(-12px)' } },
                floatAlt: { '0%,100%': { transform: 'translateY(0) rotate(0)' }, '50%': { transform: 'translateY(10px) rotate(2deg)' } },
                fadeUp: { '0%': { opacity: '0', transform: 'translateY(22px)' }, '100%': { opacity: '1', transform: 'translateY(0)' } },
                flash: { '0%,100%': { opacity: '1', transform: 'scale(1)' }, '50%': { opacity: '.55', transform: 'scale(1.18)' } },
                drift: { '0%,100%': { transform: 'translate(0,0) scale(1)' }, '33%': { transform: 'translate(30px,-24px) scale(1.08)' }, '66%': { transform: 'translate(-22px,18px) scale(.94)' } },
                ring: { '0%': { transform: 'translate(-50%,-50%) scale(.82)', opacity: '.55' }, '100%': { transform: 'translate(-50%,-50%) scale(1.18)', opacity: '0' } },
                ecgRun: { '0%': { strokeDashoffset: '1000', opacity: '0' }, '10%': { opacity: '1' }, '85%': { opacity: '1' }, '100%': { strokeDashoffset: '0', opacity: '0' } },
                kenburns: { '0%': { transform: 'scale(1)' }, '100%': { transform: 'scale(1.09)' } },
                // 21st.dev-style hero motion: flowing background paths, word-by-word headline, shimmering button, drifting gradient text, blinking eyes.
                pathFlow: { '0%': { strokeDashoffset: '1', opacity: '.15' }, '40%': { opacity: '.7' }, '100%': { strokeDashoffset: '-1', opacity: '.15' } },
                wordIn: { '0%': { opacity: '0', transform: 'translateY(.55em)', filter: 'blur(8px)' }, '100%': { opacity: '1', transform: 'none', filter: 'blur(0)' } },
                shimmer: { '0%': { transform: 'translateX(-130%) skewX(-18deg)' }, '60%,100%': { transform: 'translateX(330%) skewX(-18deg)' } },
                gradientShift: { '0%,100%': { backgroundPosition: '0% 50%' }, '50%': { backgroundPosition: '100% 50%' } },
                blink: { '0%,92%,100%': { transform: 'scaleY(1)' }, '96%': { transform: 'scaleY(.1)' } },
            },
            animation: {
                float: 'float 5s ease-in-out infinite',
                'float-slow': 'float 7s ease-in-out infinite',
                'float-alt': 'floatAlt 6s ease-in-out infinite',
                'fade-up': 'fadeUp .7s ease-out both',
                flash: 'flash 1.8s ease-in-out infinite',
                drift: 'drift 18s ease-in-out infinite',
                'drift-slow': 'drift 26s ease-in-out infinite reverse',
                kenburns: 'kenburns 9s ease-out both',
                ring: 'ring 4.5s ease-out infinite',
                'ecg-run': 'ecgRun 5.5s linear infinite',
                'path-flow': 'pathFlow 14s linear infinite',
                shimmer: 'shimmer 3.4s ease-in-out infinite',
                'gradient-shift': 'gradientShift 6s ease-in-out infinite',
                blink: 'blink 5s ease-in-out infinite',
            },
        },
    },
    plugins: [],
};

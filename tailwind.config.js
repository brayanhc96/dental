import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

// Tokens: docs/referencia/guia-construccion-dentiflow-v2.md §3. Valores en resources/css/app.css (claro/oscuro).
const token = (name) => `var(--${name})`;

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './app/Enums/**/*.php',
    ],

    theme: {
        extend: {
            screens: { xs: '560px', md: '760px', nav: '900px' },
            colors: Object.fromEntries(
                ['bg', 'card', 'ink', 'ink-2', 'mute', 'line', 'line-field', 'rail', 'rail-hover', 'rail-accent', 'accent', 'accent-2', 'accent-50',
                    'primary', 'danger', 'danger-50', 'warn', 'warn-50', 'info', 'info-50', 'ok', 'ok-50', 'odonto-blue', 'odonto-red']
                    .map((n) => [n, token(n)]),
            ),
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
                display: ['"Plus Jakarta Sans"', 'Inter', ...defaultTheme.fontFamily.sans],
                num: ['"Space Grotesk"', 'Inter', ...defaultTheme.fontFamily.sans],
            },
            borderRadius: { sm: '8px', md: '10px', lg: '12px', xl: '16px' },
            boxShadow: { card: '0 10px 24px -20px rgba(14,19,32,.22)' },
            transitionTimingFunction: { out: 'cubic-bezier(.23,1,.32,1)' },
        },
    },

    plugins: [forms],
};

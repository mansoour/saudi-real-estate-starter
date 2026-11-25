import defaultTheme from 'tailwindcss/defaultTheme';
import colors from 'tailwindcss/colors';
import plugin from 'tailwindcss/plugin';
import forms from '@tailwindcss/forms';
import typography from '@tailwindcss/typography';

const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

/** A colour scale whose shades are CSS variables ("r g b"), so a theme can swap them. */
const variableScale = (name) => Object.fromEntries(SHADES.map((shade) => [shade, `rgb(var(--${name}-${shade}) / <alpha-value>)`]));

const rgba = (hex, alpha) => {
    const [r, g, b] = hex.match(/[0-9a-f]{2}/gi).map((part) => parseInt(part, 16));

    return `rgb(${r} ${g} ${b} / ${alpha})`;
};

/**
 * Dark theme for the status colours (alerts, badges): light tinted backgrounds become
 * translucent, and dark text becomes light. Grays and the brand colour switch through
 * their CSS variables instead (resources/css/app.css).
 */
const darkStatusColours = plugin(({ addComponents }) => {
    const rules = {};

    for (const tone of ['red', 'orange', 'amber', 'yellow', 'green', 'emerald', 'teal', 'sky', 'blue', 'indigo', 'purple', 'rose']) {
        const scale = colors[tone];
        rules[`.dark .bg-${tone}-50, .dark .bg-${tone}-100`] = { backgroundColor: rgba(scale[500], 0.14) };
        rules[`.dark .bg-${tone}-200`] = { backgroundColor: rgba(scale[500], 0.28) };
        rules[`.dark .border-${tone}-100, .dark .border-${tone}-200, .dark .border-${tone}-300`] = { borderColor: rgba(scale[500], 0.4) };
        rules[`.dark .text-${tone}-600, .dark .text-${tone}-700`] = { color: scale[300] };
        rules[`.dark .text-${tone}-800, .dark .text-${tone}-900`] = { color: scale[200] };
    }

    addComponents(rules);
});

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/app/src/**/*.{vue,ts}',
    ],

    // Dark mode is switched on in administration (Settings → Appearance); the page head
    // adds `dark` to <html> from the visitor's choice or the default.
    darkMode: 'class',

    theme: {
        extend: {
            fontFamily: {
                // Styling supplies local defaults or selected Google Fonts.
                sans: ['var(--font-body)', ...defaultTheme.fontFamily.sans],
                display: ['var(--font-heading)', ...defaultTheme.fontFamily.sans],
            },
            backgroundColor: { white: 'rgb(var(--surface) / <alpha-value>)', brand: variableScale('brand-fill') },
            borderColor: { gray: { 100: 'rgb(var(--border) / <alpha-value>)', 200: 'rgb(var(--border) / <alpha-value>)', 300: 'rgb(var(--border) / <alpha-value>)' } },
            gradientColorStops: { brand: variableScale('brand-fill') },
            colors: {
                // The brand colour is set in administration (Styling): each shade is a CSS
                // variable written into the page head by Styling; fallbacks live in
                // resources/css/app.css. Views use `brand-*`, never a raw palette name.
                brand: variableScale('brand'),
                ...Object.fromEntries(['primary', 'cream', 'accent', 'sage', 'surface', 'on-primary', 'on-accent'].map(name => [name, `rgb(var(--${name}) / <alpha-value>)`])),
                // Grays are variables too, so the dark theme inverts them everywhere.
                gray: variableScale('gray'),
            },
        },
    },

    plugins: [forms, typography, darkStatusColours],
};

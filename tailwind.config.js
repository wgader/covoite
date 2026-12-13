/**
 * Configuration Tailwind CSS (compilee par symfonycasts/tailwind-bundle, voir config/packages/symfonycasts_tailwind.yaml).
 * "content" = les fichiers ou chercher les classes utilisees : seules celles-ci finissent dans le CSS.
 * @type {import('tailwindcss').Config}
 */
module.exports = {
    content: [
        './templates/**/*.html.twig',
        './assets/**/*.js',
        '!./assets/vendor/**',
        './src/**/*.php',
    ],
    theme: {
        extend: {
            // Charte graphique Covoite
            fontFamily: { sans: ['Sora', 'ui-sans-serif', 'system-ui', 'sans-serif'] },
            colors: {
                brand: { DEFAULT: '#0F2D24', light: '#1a4a3a' },
                lime:  { DEFAULT: '#8DC63F', hover: '#7ab535', soft: '#EEF6E2' },
                cream: '#F5F5F0',
                ink:   '#2C2C2C',
            },
            boxShadow: {
                card: '0 1px 2px rgba(15,45,36,.04), 0 8px 24px -12px rgba(15,45,36,.12)',
                pop:  '0 24px 60px -20px rgba(15,45,36,.35)',
            },
        },
    },
    plugins: [],
};

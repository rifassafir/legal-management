import preset from './vendor/filament/support/tailwind.config.preset';
import defaultTheme from 'tailwindcss/defaultTheme';

/** @type {import('tailwindcss').Config} */
export default {
    presets: [preset],
    content: [
        // App front-end (resources/views/welcome.blade.php etc.)
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/**/*.blade.php',
        './resources/**/*.js',

        // Filament admin panel: our own Resources/Pages/RelationManagers
        // (form/table builder calls generate classes dynamically) plus any
        // custom Blade views we wrote for it, e.g. role-permission-matrix.
        './app/Filament/**/*.php',
        './resources/views/filament/**/*.blade.php',

        // Filament's own package views — required so classes referenced
        // inside vendor Blade components are included in our compiled CSS.
        './vendor/filament/**/*.blade.php',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
        },
    },
    plugins: [],
};

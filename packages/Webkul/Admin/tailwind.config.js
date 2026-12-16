/** @type {import('tailwindcss').Config} */
module.exports = {
    content: ["./src/Resources/**/*.blade.php", "./src/Resources/**/*.js"],

    theme: {
        container: {
            center: true,

            screens: {
                "4xl": "1920px",
            },

            padding: {
                DEFAULT: "16px",
            },
        },

        screens: {
            sm: "525px",
            md: "768px",
            lg: "1024px",
            xl: "1240px",
            "2xl": "1440px",
            "3xl": "1680px",
            "4xl": "1920px",
        },

        extend: {
            /**
             * Apple Human Interface Guidelines tokens.
             *
             * The views use Tailwind's stock palette names, so the system
             * colors are mapped onto those names: every page picks up the
             * Apple look without touching its markup.
             */
            colors: {
                brandColor: "var(--brand-color)",

                // System grays (light: systemGray6 → systemGray, dark: elevated surfaces).
                gray: {
                    50: "#F9F9FB",
                    100: "#F2F2F7",
                    200: "#E5E5EA",
                    300: "#D1D1D6",
                    400: "#AEAEB2",
                    500: "#8E8E93",
                    600: "#636366",
                    700: "#48484A",
                    800: "#2C2C2E",
                    900: "#1C1C1E",
                    950: "#0B0B0C",
                },

                blue: { 500: "#0A84FF", 600: "#007AFF", 700: "#0062CC" },
                green: { 500: "#30D158", 600: "#34C759", 700: "#248A3D" },
                red: { 500: "#FF453A", 600: "#FF3B30", 700: "#D70015" },
                orange: { 500: "#FF9F0A", 600: "#FF9500", 700: "#C93400" },
                yellow: { 500: "#FFD60A", 600: "#FFCC00", 700: "#B25000" },
                indigo: { 500: "#5E5CE6", 600: "#5856D6", 700: "#3634A3" },
                purple: { 500: "#BF5AF2", 600: "#AF52DE", 700: "#8944AB" },
                pink: { 500: "#FF375F", 600: "#FF2D55", 700: "#D30F45" },
                teal: { 500: "#40C8E0", 600: "#30B0C7", 700: "#008299" },
                cyan: { 500: "#64D2FF", 600: "#32ADE6", 700: "#0071A4" },
            },

            fontFamily: {
                // Kept under the "inter" name the views already use: SF on Apple platforms, Inter elsewhere.
                inter: [
                    "-apple-system",
                    "BlinkMacSystemFont",
                    '"SF Pro Text"',
                    '"SF Pro Display"',
                    "Inter",
                    "system-ui",
                    '"Helvetica Neue"',
                    "Arial",
                    "sans-serif",
                ],
                icon: ['icomoon']
            },

            // Larger, softer corners, as on Apple platforms.
            borderRadius: {
                DEFAULT: "6px",
                md: "8px",
                lg: "12px",
                xl: "16px",
                "2xl": "20px",
            },

            // Diffuse, low-contrast elevation instead of hard drop shadows.
            boxShadow: {
                sm: "0 1px 2px rgba(0, 0, 0, 0.04)",
                DEFAULT: "0 1px 3px rgba(0, 0, 0, 0.06), 0 1px 2px rgba(0, 0, 0, 0.04)",
                md: "0 4px 12px rgba(0, 0, 0, 0.06), 0 1px 3px rgba(0, 0, 0, 0.04)",
                lg: "0 10px 30px rgba(0, 0, 0, 0.08), 0 2px 6px rgba(0, 0, 0, 0.04)",
                xl: "0 20px 50px rgba(0, 0, 0, 0.12), 0 4px 12px rgba(0, 0, 0, 0.05)",
                "2xl": "0 30px 70px rgba(0, 0, 0, 0.16)",
            },

            transitionTimingFunction: {
                DEFAULT: "cubic-bezier(0.25, 0.1, 0.25, 1)",
            },
        },
    },
    
    darkMode: 'class',

    plugins: [],

    safelist: [
        {
            pattern: /icon-/,
        }
    ]
};
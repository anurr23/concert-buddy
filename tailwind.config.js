/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    './*.php',
    './auth/**/*.php',
    './user/**/*.php',
    './admin/**/*.php',
    './includes/**/*.php',
    './assets/js/**/*.js',
  ],
  theme: {
    extend: {
      colors: {
        brand: {
          50: '#F8F0FD',
          100: '#F1E4FB',
          200: '#EADCF6',
          300: '#D9BDF0',
          400: '#C48FE5',
          500: '#B25FE0',
          600: '#9B51D0',
          700: '#7B3BB5',
          800: '#5B2A8C',
          900: '#3D1C5F',
          950: '#2A1245',
        },
        ink: '#2E1F4A',
        muted: '#8A7AA5',
        line: '#EADCF6',
        surface: '#F6EEFC',
        pink: '#E45BAF',
      },
      fontFamily: {
        sans: ['Poppins', 'Segoe UI', 'Tahoma', 'Arial', 'sans-serif'],
      },
      boxShadow: {
        soft: '0 6px 22px rgba(123, 59, 181, .10)',
        card: '0 2px 10px rgba(123, 59, 181, .08)',
        lift: '0 18px 40px -12px rgba(91, 42, 140, .28)',
        glow: '0 0 0 6px rgba(178, 95, 224, .14)',
      },
      borderRadius: {
        '2xl': '1rem',
        '3xl': '1.5rem',
        '4xl': '2rem',
      },
      backgroundImage: {
        'brand-gradient': 'linear-gradient(135deg, #B25FE0 0%, #8A3FC4 100%)',
        'brand-deep': 'linear-gradient(160deg, #2E1F4A 0%, #4B2475 55%, #5B2A8C 100%)',
        'mesh': 'radial-gradient(circle at 15% 10%, rgba(190,120,235,.22), transparent 38%), radial-gradient(circle at 85% 0%, rgba(228,91,175,.16), transparent 32%), radial-gradient(circle at 50% 100%, rgba(123,59,181,.10), transparent 45%)',
      },
      keyframes: {
        float: {
          '0%, 100%': { transform: 'translateY(0)' },
          '50%': { transform: 'translateY(-8px)' },
        },
        'fade-up': {
          '0%': { opacity: '0', transform: 'translateY(12px)' },
          '100%': { opacity: '1', transform: 'translateY(0)' },
        },
        pulseGlow: {
          '0%, 100%': { boxShadow: '0 0 0 0 rgba(178,95,224,.35)' },
          '50%': { boxShadow: '0 0 0 14px rgba(178,95,224,0)' },
        },
        equalizer: {
          '0%, 100%': { height: '30%' },
          '50%': { height: '100%' },
        },
        marquee: {
          '0%': { transform: 'translateX(0)' },
          '100%': { transform: 'translateX(-50%)' },
        },
      },
      animation: {
        float: 'float 5s ease-in-out infinite',
        'fade-up': 'fade-up .45s ease-out both',
        'pulse-glow': 'pulseGlow 2.4s ease-in-out infinite',
        equalizer: 'equalizer 1s ease-in-out infinite',
        marquee: 'marquee 22s linear infinite',
      },
    },
  },
  plugins: [],
};

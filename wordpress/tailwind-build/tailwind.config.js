module.exports = {
  darkMode: 'class',
  content: ['./content/**/*.html'],
  // The risk-band colors (emerald/amber/rose) are built at runtime as
  // string concatenation -- 'text-' + band.color + '-400' and
  // 'bg-' + band.color + '-500' -- in riskBand()/setBar()/runScrub() on
  // the homepage and the stats/scrub widget. Tailwind's content scanner
  // only finds literal class strings, so these never appear as a
  // contiguous token in the HTML source and would get purged without
  // being safelisted explicitly.
  safelist: [
    'text-emerald-400', 'text-amber-400', 'text-rose-400',
    'bg-emerald-500', 'bg-amber-500', 'bg-rose-500'
  ],
  theme: {
    extend: {
      colors: {
        brand: {
          dark: '#0B0F17',
          card: '#161C28',
          border: '#232D3F',
          accent: '#3B82F6',
          emerald: '#10B981',
          rose: '#F43F5E',
          amber: '#F59E0B'
        }
      }
    }
  }
};

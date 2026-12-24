/** Ikony lišty a hlavičky (vlastní tahové SVG 24×24, barva = currentColor). */
const P: Record<string, string> = {
  overview: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
  races: 'M3 17c2 0 2-1.5 4.5-1.5S10 17 12 17s2-1.5 4.5-1.5S19 17 21 17M3 21c2 0 2-1.5 4.5-1.5S10 21 12 21s2-1.5 4.5-1.5S19 21 21 21M7 14l3-9h4l3 9M9.5 9h5',
  calendar: 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4M8 14h2M12 14h2M16 14h0M8 17h2M12 17h2',
  series: 'M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0zM7 6H4v1a3 3 0 0 0 3 3M17 6h3v1a3 3 0 0 1-3 3',
  ranking: 'M4 20V12h4v8M10 20V6h4v14M16 20v-5h4v5M3 20h18',
  points: 'M5 5h14v14H5zM9 9h6M9 12h6M9 15h3',
  persons: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 4.5a3.5 3.5 0 0 1 0 6.5M18 14c2 .7 3 2.8 3 6',
  accounts: 'M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM3 20c0-3.3 2.7-6 7-6 1.2 0 2.3.2 3.2.6M16 15h6v5h-6zM17.5 15v-1.5a1.5 1.5 0 0 1 3 0V15',
  clubs: 'M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6zM9 12l2 2 4-4',
  users: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4.4 3.6-8 8-8s8 3.6 8 8',
  settings: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1',
  ops: 'M4 6h16v5H4zM4 13h16v5H4zM7 8.5h.01M7 15.5h.01M11 8.5h5M11 15.5h5',
  audit: 'M6 3h9l4 4v14H6zM14 3v5h5M9 12h7M9 15h7M9 18h4',
  entries: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM3 20c0-3.3 2.7-6 6-6 1.4 0 2.6.4 3.6 1.2M16 14v6M13 17h6',
  sprint: 'M4 7h10M4 12h16M4 17h10M17 5l3 2-3 2M17 15l3 2-3 2',
  technical: 'M4 19c3 0 3-14 6-14s3 14 6 14 3-8 4-8',
  ld: 'M12 21a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM12 9v4l2.5 2M10 2h4',
  para: 'M12 6a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM10 9h4M12 9v5h4l2 5M10 12a5 5 0 1 0 6.5 6.5',
  schedule: 'M4 5h16v15H4zM4 9h16M8 3v4M16 3v4M7 12h4M7 15h7M7 18h3',
  relay: 'M3 12h5M16 12h5M8 12a4 4 0 1 0 8 0 4 4 0 0 0-8 0M5 9l3 3-3 3M19 9l-3 3 3 3',
  cup: 'M8 21h8M12 16v5M6 3h12v6a6 6 0 0 1-12 0zM9 8h6',
  results: 'M7 21h10M12 17v4M8 3h8v7a4 4 0 0 1-8 0zM5 3h14',
  devices: 'M3 5h13v10H3zM1 18h17M19 8h4v12h-4zM20.5 17h1',
  pay: 'M3 6h18v12H3zM3 10h18M7 15h4',
  chip: 'M7 7h10v10H7zM10 3v4M14 3v4M10 17v4M14 17v4M3 10h4M3 14h4M17 10h4M17 14h4M10 10h4v4h-4z',
  videos: 'M3 6h13v12H3zM16 10l5-3v10l-5-3M7 10l3 2-3 2z',
  search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-5-5',
  back: 'M15 18l-6-6 6-6',
  user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4.4 3.6-8 8-8s8 3.6 8 8',
  logout: 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10',
  ext: 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
  print: 'M7 9V3h10v6M7 17H4v-7h16v7h-3M7 14h10v7H7z',
  download: 'M12 3v12M7 10l5 5 5-5M4 21h16',
  plus: 'M12 5v14M5 12h14',
  check: 'M5 12l5 5 9-10',
  warn: 'M12 3l10 18H2zM12 10v5M12 18h.01',
  wave: 'M2 12c2.5 0 2.5-3 5-3s2.5 3 5 3 2.5-3 5-3 2.5 3 5 3M2 17c2.5 0 2.5-3 5-3s2.5 3 5 3 2.5-3 5-3 2.5 3 5 3',
  me: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4.4 3.6-8 8-8s8 3.6 8 8',
  bell: 'M6 16V11a6 6 0 1 1 12 0v5l2 2H4zM10 21h4',
  mail: 'M3 6h18v12H3zM3 7l9 6 9-6',
  import: 'M12 3v12M7 10l5 5 5-5M4 15v6h16v-6',
  theme: 'M12 3a9 9 0 1 0 9 9 7 7 0 0 1-9-9z',
};

export function Icon({ name, size = 22 }: { name: string; size?: number }) {
  return (
    <svg class="ico" width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d={P[name] ?? P.overview} />
    </svg>
  );
}

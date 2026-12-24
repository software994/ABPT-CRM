'use client';

export default function BrandLogo({ size = 30, title = 'ABPT CRM', subtitle = '', darkBg = true }) {
  return (
    <div className="flex-center" style={{ gap: 9 }}>
      <svg
        width={size}
        height={size}
        viewBox="0 0 120 120"
        fill="none"
        aria-label="ABPT Logo"
        style={{
          flexShrink: 0,
          borderRadius: '22%',
          background: '#ffffff',
          boxShadow: darkBg ? '0 1px 4px rgba(0,0,0,0.2)' : '0 1px 4px rgba(4,76,157,0.16)',
        }}
      >
        <rect width="120" height="120" rx="26" fill="#ffffff" />
        <line x1="25" y1="36" x2="50" y2="52" stroke="#0455bf" strokeWidth="10" strokeLinecap="round" />
        <circle cx="22" cy="34" r="12" fill="#0455bf" />
        <line x1="25" y1="87" x2="47" y2="75" stroke="#0455bf" strokeWidth="10" strokeLinecap="round" />
        <circle cx="22" cy="89" r="12" fill="#0455bf" />
        <path
          fillRule="evenodd"
          clipRule="evenodd"
          d="M55.2 31.5C57.9 26.8 64.7 26.8 67.4 31.5L86.4 64.5C89.1 69.2 85.7 75 80.3 75H42.3C36.9 75 33.5 69.2 36.2 64.5L55.2 31.5ZM59.4 47.2C60.2 45.8 62.3 45.8 63.1 47.2L70.8 60.6C71.6 62 70.6 63.8 69 63.8H53.6C52 63.8 51 62 51.8 60.6L59.4 47.2Z"
          fill="#0455bf"
        />
        <line x1="65" y1="56" x2="96" y2="39" stroke="#ff6b1a" strokeWidth="10" strokeLinecap="butt" />
        <circle cx="98" cy="38" r="13.5" fill="#ff6b1a" />
        <circle cx="98" cy="38" r="7.2" fill="#ffa325" />
      </svg>
      <div style={{ lineHeight: 1.15 }}>
        <div
          style={{
            fontWeight: 800,
            fontSize: size > 34 ? 17 : 13.5,
            color: darkBg ? '#ffffff' : 'var(--ev-blue-700)',
            letterSpacing: '-0.01em',
            whiteSpace: 'nowrap',
          }}
        >
          {title}
        </div>
        {subtitle ? (
          <div style={{ fontSize: 10.5, color: darkBg ? 'rgba(255,255,255,0.75)' : 'var(--ev-ink-500)' }}>
            {subtitle}
          </div>
        ) : null}
      </div>
    </div>
  );
}

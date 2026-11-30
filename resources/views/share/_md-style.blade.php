{{-- Lesbares Markdown im Kunden-Tor (Tailwind-Preflight setzt Listen/Überschriften zurück). --}}
@once
    <style>
        .gm-md { font-size: 14px; line-height: 1.65; color: var(--nx-text); }
        .gm-md > * + * { margin-top: .6em; }
        .gm-md h1, .gm-md h2, .gm-md h3, .gm-md h4 { font-weight: 600; font-size: 14px; margin-top: 1.1em; }
        .gm-md ul { list-style: disc; padding-left: 1.25em; }
        .gm-md ol { list-style: decimal; padding-left: 1.25em; }
        .gm-md li + li { margin-top: .2em; }
        .gm-md strong { font-weight: 600; }
        .gm-md a { color: var(--nx-info); text-decoration: underline; }
        .gm-md blockquote { border-left: 2px solid var(--nx-line-strong); padding-left: .8em; color: var(--nx-muted); }
    </style>
@endonce

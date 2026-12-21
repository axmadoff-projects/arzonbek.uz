<?php
/**
 * Arzonbek: the site's character. An AI helper with a doppi (Uzbek skullcap) and a magnifier.
 * ab_mascot() draws the whole character, ab_mark() only the head (logo, favicon).
 * Animation classes (blink, look, float, scan) are styled in assets/style.css.
 */
declare(strict_types=1);

function ab_doppi(): string
{
    // Black four-sided doppi with white "qalampir" (pepper) motifs.
    return '<g class="ab-doppi">'
        . '<path d="M58 66 L70 24 Q120 6 170 24 L182 66 Z" fill="#130e33"/>'
        . '<path d="M58 66 L182 66 L180 74 Q120 80 60 74 Z" fill="#231d48"/>'
        . '<g fill="#fff">'
        . '<path d="M92 50 q-8 -14 4 -24 q4 12 -4 24z"/>'
        . '<path d="M148 50 q8 -14 -4 -24 q-4 12 4 24z"/>'
        . '<path d="M120 54 q-7 -15 0 -28 q7 13 0 28z"/>'
        . '<circle cx="74" cy="58" r="2.6"/><circle cx="166" cy="58" r="2.6"/>'
        . '</g></g>';
}

function ab_face(): string
{
    return '<rect x="40" y="62" width="160" height="116" rx="46" fill="#4a33e3"/>'
        . '<rect x="56" y="80" width="128" height="82" rx="34" fill="#f2f1fe"/>'
        . '<g class="ab-eyes"><g class="ab-eye"><ellipse cx="96" cy="116" rx="10" ry="13" fill="#130e33"/><circle cx="99" cy="111" r="3.4" fill="#fff"/></g>'
        . '<g class="ab-eye"><ellipse cx="144" cy="116" rx="10" ry="13" fill="#130e33"/><circle cx="147" cy="111" r="3.4" fill="#fff"/></g></g>'
        . '<circle cx="76" cy="138" r="7" fill="#ffb3b3" opacity=".55"/><circle cx="164" cy="138" r="7" fill="#ffb3b3" opacity=".55"/>'
        . '<path d="M106 140 Q120 152 134 140" fill="none" stroke="#12a150" stroke-width="5" stroke-linecap="round"/>'
        . '<rect x="30" y="104" width="12" height="30" rx="6" fill="#321dbe"/><rect x="198" y="104" width="12" height="30" rx="6" fill="#321dbe"/>';
}

function ab_mascot(string $class = 'ab-mascot', string $label = 'Arzonbek'): string
{
    return '<svg class="' . htmlspecialchars($class) . '" viewBox="0 0 260 300" role="img" aria-label="' . htmlspecialchars($label) . '">'
        . '<ellipse class="ab-shadow" cx="122" cy="288" rx="62" ry="8" fill="#130e33" opacity=".08"/>'
        . '<g class="ab-body">'
        // body + belly screen with a price tag
        . '<rect x="70" y="176" width="104" height="92" rx="34" fill="#4a33e3"/>'
        . '<rect x="90" y="196" width="64" height="40" rx="12" fill="#fff"/>'
        . '<path d="M100 216 l8 8 l16 -16" fill="none" stroke="#12a150" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<circle cx="140" cy="216" r="5" fill="#12a150"/>'
        // left arm waving
        . '<g class="ab-wave"><rect x="40" y="186" width="40" height="20" rx="10" fill="#4a33e3" transform="rotate(-38 76 196)"/><circle cx="50" cy="170" r="12" fill="#4a33e3"/></g>'
        // right arm + magnifier
        . '<g class="ab-scan">'
        . '<rect x="160" y="196" width="46" height="20" rx="10" fill="#4a33e3" transform="rotate(-30 166 206)"/>'
        . '<line x1="206" y1="182" x2="222" y2="166" stroke="#130e33" stroke-width="9" stroke-linecap="round"/>'
        . '<circle cx="232" cy="152" r="24" fill="#e8fff2" fill-opacity=".85" stroke="#130e33" stroke-width="7"/>'
        . '<text x="232" y="160" text-anchor="middle" font-family="Golos Text,Arial,sans-serif" font-weight="800" font-size="22" fill="#12a150">%</text>'
        . '</g>'
        // legs
        . '<rect x="88" y="258" width="24" height="26" rx="10" fill="#321dbe"/><rect x="132" y="258" width="24" height="26" rx="10" fill="#321dbe"/>'
        . '<g class="ab-head">' . ab_face() . ab_doppi() . '</g>'
        . '</g></svg>';
}

function ab_mark(string $class = 'ab-mark'): string
{
    return '<svg class="' . htmlspecialchars($class) . '" viewBox="26 4 188 178" aria-hidden="true">' . ab_face() . ab_doppi() . '</svg>';
}

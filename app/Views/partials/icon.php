<?php

/**
 * Icon SVG inline, nét vuông, không dùng thư viện icon.
 * Cách dùng: View::partial('partials/icon', ['name' => 'bell', 'size' => 18])
 */

$name = (string) ($name ?? 'dot');
$size = (int) ($size ?? 20);
$class = e((string) ($class ?? ''));

$paths = [
    'search' => '<circle cx="11" cy="11" r="7"></circle><path d="M16.5 16.5 21 21"></path>',
    'bell' => '<path d="M6 16V9a6 6 0 0 1 12 0v7l2 2H4l2-2Z"></path><path d="M10 21h4"></path>',
    'user' => '<rect x="4" y="4" width="16" height="16"></rect><circle cx="12" cy="10" r="2.5"></circle><path d="M7 17c1.5-2 3-3 5-3s3.5 1 5 3"></path>',
    'menu' => '<path d="M4 7h16M4 12h16M4 17h16"></path>',
    'close' => '<path d="M6 6 18 18M18 6 6 18"></path>',
    'home' => '<path d="M4 11 12 4l8 7v9h-6v-5h-4v5H4v-9Z"></path>',
    'tag' => '<path d="M4 4h7l9 9-7 7-9-9V4Z"></path><circle cx="8.5" cy="8.5" r="1.5"></circle>',
    'chat' => '<path d="M4 5h16v11H9l-5 4V5Z"></path>',
    'exchange' => '<path d="M4 8h12l-3-3M20 16H8l3 3"></path>',
    'wallet' => '<rect x="3" y="6" width="18" height="13"></rect><path d="M3 10h18M15 14h3"></path>',
    'shield' => '<path d="M12 3 5 6v6c0 4 3 7 7 9 4-2 7-5 7-9V6l-7-3Z"></path>',
    'plus' => '<path d="M12 5v14M5 12h14"></path>',
    'check' => '<path d="M4 12l5 5L20 6"></path>',
    'alert' => '<path d="M12 4 2 20h20L12 4Z"></path><path d="M12 10v4M12 17h.01"></path>',
    'box' => '<path d="M4 8 12 4l8 4v8l-8 4-8-4V8Z"></path><path d="M4 8l8 4 8-4M12 12v8"></path>',
    'heart' => '<path d="M12 20C6 15 4 11 7 8c2-2 4-1 5 1 1-2 3-3 5-1 3 3 1 7-5 12Z"></path>',
    'chevron-down' => '<path d="M6 9l6 6 6-6"></path>',
    'arrow-left' => '<path d="M20 12H4M10 6l-6 6 6 6"></path>',
    'pin' => '<path d="M12 21c0-6 5-8 5-12a5 5 0 1 0-10 0c0 4 5 6 5 12Z"></path><circle cx="12" cy="9" r="2"></circle>',
    'star' => '<path d="M12 3.5 14.5 9.2 20.5 9.8 16.1 14 17.2 20 12 17 6.8 20 7.9 14 3.5 9.8 9.5 9.2Z"></path>',
    'grid' => '<rect x="4" y="4" width="7" height="7"></rect><rect x="13" y="4" width="7" height="7"></rect>'
        . '<rect x="4" y="13" width="7" height="7"></rect><rect x="13" y="13" width="7" height="7"></rect>',
    'settings' => '<path d="M4 8h10M18 8h2M4 16h4M12 16h8"></path><rect x="15" y="6" width="4" height="4"></rect>'
        . '<rect x="9" y="14" width="4" height="4"></rect>',
    'clock' => '<rect x="4" y="4" width="16" height="16"></rect><path d="M12 7v5l4 2"></path>',
    'download' => '<path d="M12 4v10M8 11l4 4 4-4M4 19h16"></path>',
    'dot' => '<rect x="9" y="9" width="6" height="6"></rect>',
];

$body = $paths[$name] ?? $paths['dot'];

echo '<svg class="icon ' . $class . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" '
    . 'stroke="currentColor" stroke-width="1.8" stroke-linecap="square" stroke-linejoin="miter" aria-hidden="true">'
    . $body . '</svg>';

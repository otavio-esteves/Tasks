import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { readFileSync } from 'node:fs';

// Keep the existing Phosphor classes, including the icons selected at runtime.
const icons = {
    regular: [
        'arrow-down', 'arrow-left', 'arrow-right', 'arrow-up', 'buildings', 'calendar', 'calendar-blank',
        'caret-down', 'caret-left', 'caret-right', 'caret-up', 'chart-bar', 'chart-bar-horizontal',
        'chart-pie-slice', 'check', 'check-circle', 'check-square', 'circle', 'clipboard-text', 'clock',
        'clock-countdown', 'clock-counter-clockwise', 'dots-six-vertical', 'download-simple', 'faders', 'file', 'file-pdf',
        'file-text', 'files', 'floppy-disk', 'folder', 'folder-open', 'folder-plus', 'funnel', 'gear',
        'gear-six', 'info', 'list', 'list-plus', 'lock-key', 'lock-key-open', 'magnifying-glass',
        'megaphone', 'minus-circle', 'monitor', 'moon', 'paint-brush', 'paper-plane-tilt', 'paperclip',
        'pencil-simple', 'plus', 'plus-circle', 'printer', 'scroll', 'shield', 'sign-in', 'sign-out',
        'squares-four', 'sun', 'tag', 'trash', 'upload-simple', 'user', 'user-circle-plus', 'user-focus',
        'user-gear', 'users-three', 'warning', 'warning-circle', 'x',
    ],
    duotone: [
        'buildings', 'users-three', 'wrench', 'leaf', 'heartbeat', 'graduation-cap', 'shield-check',
        'truck', 'lightbulb', 'briefcase', 'files', 'hourglass', 'warning-circle', 'calendar-x',
        'spinner-gap', 'check-circle', 'chart-bar-horizontal', 'chart-bar', 'chart-pie-slice',
        'check-square', 'clipboard-text', 'file-pdf', 'file-text', 'folder', 'gear-six', 'info',
        'lock-key', 'lock-key-open', 'megaphone', 'paint-brush', 'scroll', 'shield', 'sign-in',
        'sign-out', 'tag', 'user', 'user-focus', 'user-gear',
    ],
    bold: ['check'],
    fill: ['warning-circle'],
};

function iconStyles() {
    const rules = [];
    for (const [style, names] of Object.entries(icons)) {
        const path = new URL(import.meta.resolve('@phosphor-icons/web/' + style + '/selection.json'));
        const source = JSON.parse(readFileSync(path, 'utf8'));
        const entries = new Map(source.icons.map(entry => [entry.properties.name.split(', ')[0], entry.icon]));
        const prefix = style === 'regular' ? 'ph' : 'ph-' + style;
        for (const name of names) {
            const icon = entries.get(style === 'regular' ? name : name + '-' + style);
            if (!icon) throw new Error('Missing Phosphor icon ' + style + '/' + name);
            const svg = icon.paths.map((path, index) => {
                const opacity = icon.attrs[index]?.opacity ?? 1;
                return '<path opacity="' + opacity + '" d="' + path + '"/>';
            }).join('');
            const image = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1024 1024">' + svg + '</svg>';
            rules.push('.' + prefix + '.ph-' + name + '{--icon:url("data:image/svg+xml,' + encodeURIComponent(image) + '")}');
        }
    }
    return rules.join('\n');
}

export default defineConfig({
    plugins: [
        {
            name: 'task-icons',
            resolveId(id) {
                if (id === 'virtual:task-icons.css') return '\0' + id;
            },
            load(id) {
                if (id === '\0virtual:task-icons.css') return iconStyles();
            },
        },
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
});

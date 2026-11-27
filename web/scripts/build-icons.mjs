// Copies the Lucide icons the app uses into resources/icons/*.svg (inner markup only).
// Lucide is ISC-licensed (https://lucide.dev/license). Run after changing the list:  node scripts/build-icons.mjs
// The app has no runtime dependency on lucide: App\Support\Icons reads these small files.
import { readFileSync, writeFileSync, mkdirSync, existsSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const src = resolve(root, 'node_modules/lucide-static/icons');
const out = resolve(root, 'resources/icons');
mkdirSync(out, { recursive: true });

// our name => lucide name
const ICONS = {
  // navigation and objects
  home: 'house', 'layout-dashboard': 'layout-dashboard', calendar: 'calendar', 'calendar-days': 'calendar-days',
  'calendar-check': 'calendar-check', 'calendar-x': 'calendar-x', users: 'users', user: 'user', 'user-round': 'user-round',
  stethoscope: 'stethoscope', bell: 'bell', video: 'video', clock: 'clock', chart: 'chart-column', 'trending-up': 'trending-up',
  cog: 'settings', document: 'file-text', shield: 'shield-check', 'credit-card': 'credit-card', wallet: 'wallet', tag: 'tag',
  mail: 'mail', heart: 'heart-pulse', key: 'key-round', lock: 'lock', globe: 'globe', smartphone: 'smartphone',
  'badge-check': 'badge-check', star: 'star', 'map-pin': 'map-pin', hospital: 'hospital', inbox: 'inbox', zap: 'zap',
  // actions
  search: 'search', check: 'check', 'circle-check': 'circle-check', 'circle-x': 'circle-x', x: 'x', plus: 'plus', pencil: 'pencil',
  trash: 'trash-2', logout: 'log-out', menu: 'menu', download: 'download', refresh: 'refresh-cw', 'external-link': 'external-link',
  ellipsis: 'ellipsis', filter: 'filter', eye: 'eye', 'eye-off': 'eye-off', 'panel-left-close': 'panel-left-close',
  'panel-left-open': 'panel-left-open', 'circle-help': 'circle-help',
  // arrows and chevrons
  'chevron-right': 'chevron-right', 'chevron-left': 'chevron-left', 'chevron-down': 'chevron-down', 'chevron-up': 'chevron-up',
  'arrow-left': 'arrow-left', 'arrow-right': 'arrow-right', 'arrow-up-right': 'arrow-up-right',
  // feedback
  exclamation: 'circle-alert', info: 'info',
  // call controls
  mic: 'mic', 'mic-off': 'mic-off', 'video-off': 'video-off', 'phone-x': 'phone-off', 'camera-switch': 'switch-camera',
  speaker: 'volume-2', maximize: 'maximize', minimize: 'minimize', signal: 'signal',
  // specialty icons admins can pick
  brain: 'brain', sparkles: 'sparkles', baby: 'baby', activity: 'activity',
};

let missing = [];
for (const [name, lucide] of Object.entries(ICONS)) {
  const file = resolve(src, `${lucide}.svg`);
  if (!existsSync(file)) { missing.push(`${name} -> ${lucide}`); continue; }
  const svg = readFileSync(file, 'utf8');
  const inner = svg.replace(/<!--[\s\S]*?-->/g, '').replace(/<svg[\s\S]*?>/, '').replace(/<\/svg>\s*$/, '')
    .split('\n').map((l) => l.trim()).filter(Boolean).join('');
  writeFileSync(resolve(out, `${name}.svg`), inner + '\n');
}
console.log(`wrote ${Object.keys(ICONS).length - missing.length} icons to resources/icons`);
if (missing.length) { console.error('MISSING in this lucide version:', missing.join(', ')); process.exit(1); }

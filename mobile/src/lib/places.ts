import type { Farm } from './farm';

export type Tool = { url: string; feature: string | null; area: string | null; to: string; name: string; icon: string; about: string };

/** The tools on the phone. "url" is the same tool in the admin panel, so both open up together. */
const TOOLS: Tool[] = [
  { url: '/admin/enterprises', feature: 'batches', area: 'production', to: '/new', name: 'Start a batch or field', icon: 'sprout', about: 'Choose what you farm. Its calendar and records are set up for you.' },
  { url: '/admin/doctor', feature: 'doctor', area: 'doctor', to: '/doctor', name: 'Doctor', icon: 'camera', about: 'Photograph a sick plant or animal. See the likely cause and what to do first.' },
  { url: '/admin/feeding', feature: 'feeding', area: null, to: '/feeding', name: 'Feeding guides', icon: 'book', about: 'What to feed, how much and when, for the number of animals you have.' },
  { url: '/admin/community', feature: 'community', area: null, to: '/community', name: 'Community', icon: 'chat', about: 'Ask and learn from people who farm the same things.' },
  { url: '/admin/store', feature: 'store', area: null, to: '/store', name: 'Store', icon: 'store', about: 'Order feed, medicine and equipment at member prices.' },
  { url: '/admin/finance', feature: 'finance.cash', area: 'finance', to: '/money', name: 'Money', icon: 'wallet', about: 'Write down money in and money out. See your profit.' },
  { url: '/admin/tools', feature: 'tools', area: null, to: '/tools', name: 'Calculators', icon: 'calc', about: 'Sell now or wait, break-even price, planting numbers and more.' },
  { url: '/admin/m/animals', feature: 'm.animals', area: 'production', to: '/animal', name: 'Find an animal', icon: 'scan', about: 'Read an ear tag and see its record.' },
  { url: '/admin/advisor', feature: 'advisor', area: 'finance', to: '/ask', name: 'Profit adviser', icon: 'chart', about: 'Ask about your own farm in plain words.' },
  { url: '/admin/devices', feature: 'devices', area: 'devices', to: '/devices', name: 'Devices', icon: 'bluetooth', about: 'Sensors, scales and Bluetooth instruments.' },
];

/** Allowed by the package and the person's role. "ready" ones have opened up for this person. */
export function tools(farm: Farm): { tool: Tool; ready: boolean }[] {
  return TOOLS.filter(t => (!t.feature || farm.features.includes(t.feature)) && (!t.area || farm.areas.includes(t.area)))
    .map(tool => ({ tool, ready: farm.shown.includes(tool.url) }));
}

/** Where a setup step is done on the phone. null = only in the admin panel. */
export function stepPlace(key: string, farm: Farm): string | null {
  const fed = farm.cycles.find(c => c.feeding);
  if (key === 'place' || key === 'size') return farm.farm.owner ? '/welcome' : null;
  if (key === 'batch') return '/new';
  if (key === 'feeding') return fed ? `/feeding/${fed.enterprise}?cycle=${fed.id}` : null;
  if (key === 'record') return farm.cycles.length ? `/cycle/${farm.cycles[0].id}` : '/new';
  if (key === 'money') return '/money';
  return null;
}
export const toolFor = (url: string) => TOOLS.find(t => t.url === url) ?? null;

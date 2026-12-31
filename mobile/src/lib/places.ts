import type { Farm } from './farm';
import { pageLink, route } from './pages';

export type Tool = { url: string; feature: string | null; area: string | null; to: string; name: string; icon: string; about: string };

/** The tools on the phone. "url" is the same tool in the admin panel, so both open up together. */
const TOOLS: Tool[] = [
  { url: '/admin/enterprises', feature: 'batches', area: 'production', to: '/new', name: 'Start a batch or field', icon: 'sprout', about: 'Choose what you farm. Its calendar and records are set up for you.' },
  { url: '/admin/doctor', feature: 'doctor', area: 'doctor', to: '/doctor', name: 'Doctor', icon: 'camera', about: 'Photograph a sick plant or animal. See the likely cause and what to do first.' },
  { url: '/admin/health', feature: 'health', area: 'production', to: '/health', name: 'Treatments and sprays', icon: 'drop', about: 'Every vaccine, dip, spray and check, with the dose and the day.' },
  { url: '/admin/weather', feature: 'weather', area: null, to: '/weather', name: 'Weather', icon: 'rain', about: 'The days ahead for what you farm, when to spray and plant, and what to do.' },
  { url: '/admin/fires', feature: 'fires', area: null, to: '/live/fires', name: 'Fires near you', icon: 'heat', about: 'Fires satellites saw near your farm in the last day, and if the wind blows to you.' },
  { url: '/admin/satellite', feature: 'satellite', area: null, to: '/live/satellite', name: 'Fields from above', icon: 'search', about: 'See from space which part of a field is weaker.' },
  { url: '/admin/soil', feature: 'soil', area: null, to: '/live/soil', name: 'Soil and lime', icon: 'sprout', about: 'How acid your land is, what it is short of, and how much lime to give.' },
  { url: '/admin/prices', feature: 'prices', area: null, to: '/live/prices', name: 'Food prices', icon: 'store', about: 'Prices in towns near you, and the best months to sell.' },
  { url: '/admin/rates', feature: 'rates', area: 'finance', to: '/live/rates', name: 'Exchange rates', icon: 'calc', about: 'Today\'s rates, and what an amount is worth.' },
  { url: '/admin/insights', feature: 'insights', area: null, to: pageLink('/admin/insights'), name: 'Insights', icon: 'star', about: 'What your records say about money, growth and losses, and what to do.' },
  { url: '/admin/builder', feature: 'builder', area: null, to: '/builder', name: 'Farm builder', icon: 'home', about: 'Design a house, pond, kraal or field. See the plan, materials and cost.' },
  { url: '/admin/feeding', feature: 'feeding', area: null, to: '/feeding', name: 'Feeding guides', icon: 'book', about: 'What to feed, how much and when, for the number of animals you have.' },
  { url: '/admin/community', feature: 'community', area: null, to: '/community', name: 'Community', icon: 'chat', about: 'Ask and learn from people who farm the same things.' },
  { url: '/admin/store', feature: 'store', area: null, to: pageLink('/admin/store'), name: 'Store', icon: 'store', about: 'Order feed, medicine and equipment at member prices.' },
  { url: '/admin/finance', feature: 'finance.cash', area: 'finance', to: '/money', name: 'Money', icon: 'wallet', about: 'Write down money in and money out. See your profit.' },
  { url: '/admin/tools', feature: 'tools', area: null, to: '/tools', name: 'Calculators', icon: 'calc', about: 'Sell now or wait, break-even price, planting numbers and more.' },
  { url: '/admin/m/animals', feature: 'm.animals', area: 'production', to: '/animal', name: 'Find an animal', icon: 'scan', about: 'Read an ear tag and see its record.' },
  { url: '/admin/advisor', feature: 'advisor', area: 'finance', to: pageLink('/admin/advisor'), name: 'Profit adviser', icon: 'chart', about: 'Ask about your own farm in plain words.' },
  { url: '/admin/devices', feature: 'devices', area: 'devices', to: '/devices', name: 'Devices', icon: 'bluetooth', about: 'Sensors, scales and Bluetooth instruments.' },
];

/** Allowed by the package and the person's role. "ready" ones have opened up for this person. */
export function tools(farm: Farm): { tool: Tool; ready: boolean }[] {
  return TOOLS.filter(t => (!t.feature || farm.features.includes(t.feature)) && (!t.area || farm.areas.includes(t.area)))
    .map(tool => ({ tool, ready: farm.shown.includes(tool.url) }));
}

/** Where a setup step is done: a screen of the phone, or the same page as on the website. */
export function stepPlace(key: string, farm: Farm): string | null {
  return own(key, farm) ?? route(farm.setup.find(s => s.key === key)?.url ?? '/admin/start');
}
function own(key: string, farm: Farm): string | null {
  const fed = farm.cycles.find(c => c.feeding);
  if ((key === 'place' || key === 'size') && farm.farm.owner) return '/welcome';
  if (key === 'pin') return '/place';
  if (key === 'batch') return '/new';
  if (key === 'feeding' && fed) return `/feeding/${fed.enterprise}?cycle=${fed.id}`;
  if (key === 'record') return farm.cycles.length ? `/cycle/${farm.cycles[0].id}` : '/new';
  if (key === 'money') return '/money';
  return null;
}
export const toolFor = (url: string) => TOOLS.find(t => t.url === url) ?? null;

export type Topic = { key: string; title: string; means: string; why: string; how: string[]; call: string | null; words: string[] };

// Keep these two rules the same as backend/app/Support/Help.php. tests/help.test.mjs checks them.
const BROAD = ['feeding-plan', 'medicine-care', 'planting-time', 'harvest-store', 'water', 'weeding', 'order-early'];
const isLetter = (c: string | undefined) => c !== undefined && c >= 'a' && c <= 'z';

/** The explanation for an instruction: the topic named first in it, and an exact one before a broad one. */
export function findTopic(topics: Topic[], instruction: string): Topic | null {
  const text = instruction.toLowerCase() + ' ';
  let best: { rank: [number, number, number]; topic: Topic } | null = null;
  for (const topic of topics) {
    for (const word of topic.words) {
      let at = text.indexOf(word);
      // A word must begin where a word begins, so "vat" is not found in "cultivate".
      while (at > 0 && isLetter(text[at - 1])) at = text.indexOf(word, at + 1);
      if (at < 0) continue;
      const rank: [number, number, number] = [BROAD.includes(topic.key) ? 1 : 0, at, -word.length];
      const i = best ? rank.findIndex((v, n) => v !== best!.rank[n]) : 0;
      if (!best || (i >= 0 && rank[i] < best.rank[i])) best = { rank, topic };
    }
  }
  return best?.topic ?? null;
}

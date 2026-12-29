export type Community = { slug: string; name: string; icon: string; about: string | null; members: number; posts: number; joined: boolean };
export const count = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;
export type Post = { id: number; kind: Kind; body: string; author: string; author_id: number; mine: boolean; community: { slug: string; name: string; icon: string }; photos: string[]; comments: number; helpful: number; marked: boolean; hidden: boolean; ago: string };
export type Comment = { id: number; body: string; author: string; author_id: number; mine: boolean; ago: string };
export type Kind = 'question' | 'experience' | 'photo' | 'tip';
export const KINDS: [Kind, string][] = [['question', 'Question'], ['experience', 'Experience'], ['photo', 'Photo'], ['tip', 'Tip']];
export const REASONS: [string, string][] = ['Dangerous advice', 'Scam or selling fakes', 'Abuse or hate', 'Private information', 'Spam', 'Something else'].map(r => [r, r]);

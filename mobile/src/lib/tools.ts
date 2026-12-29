import { useEffect, useState } from 'react';
import { api } from './farm';
import { read, write } from './storage';

export type Tool = { key: string; name: string; group: string; about: string; inputs: [string, string, number, string][] };

/** Calculator definitions, kept on the phone after the first load. */
export function useTools(): { tools: Tool[]; error: string } {
  const [tools, setTools] = useState<Tool[]>([]);
  const [error, setError] = useState('');
  useEffect(() => {
    void (async () => {
      const saved = await read<Tool[]>('tools');
      if (saved) setTools(saved);
      try { const fresh = await api<Tool[]>('tools'); setTools(fresh); await write('tools', fresh); } catch (e) { if (!saved) setError((e as Error).message); }
    })();
  }, []);
  return { tools, error };
}

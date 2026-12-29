// Pure byte decoders for Bluetooth LE devices. No imports, so they can be tested with plain Node.

export type Values = Record<string, number>;

export function fromBase64(text: string): Uint8Array {
  const raw = atob(text);
  return Uint8Array.from(raw, c => c.charCodeAt(0));
}

const little = (b: Uint8Array, at: number, size: number, signed: boolean) => {
  let v = 0;
  for (let i = size - 1; i >= 0; i--) v = v * 256 + b[at + i];
  return signed && b[at + size - 1] & 0x80 ? v - 2 ** (8 * size) : v;
};

// BTHome v2 object id: [metric or null to skip, bytes, factor, signed]. https://bthome.io/format/
const BTHOME: Record<number, [string | null, number, number, boolean?]> = {
  0x00: ['packet', 1, 1], 0x01: ['battery', 1, 1], 0x02: ['temperature', 2, 0.01, true], 0x03: ['humidity', 2, 0.01],
  0x04: [null, 3, 1], 0x05: [null, 3, 1], 0x06: ['weight', 2, 0.01], 0x0c: [null, 2, 1], 0x12: ['co2', 2, 1],
  0x14: ['soil_moisture', 2, 0.01], 0x2e: ['humidity', 1, 1], 0x2f: ['soil_moisture', 1, 1], 0x45: ['temperature', 2, 0.1, true],
  0x56: ['ec', 2, 1], 0x57: ['temperature', 1, 1, true], 0x58: ['temperature', 1, 0.35, true],
};

/** Decodes BTHome v2 service data. Returns null for encrypted or other-version packets. */
export function decodeBTHome(b: Uint8Array): Values | null {
  if (b.length < 2 || b[0] & 1 || b[0] >> 5 !== 2) return null;
  const out: Values = {};
  let at = 1;
  while (at < b.length) {
    const type = BTHOME[b[at]];
    // Lengths are not in the packet, so nothing after an unknown object can be trusted.
    if (!type || at + 1 + type[1] > b.length) break;
    const [name, size, factor, signed] = type;
    if (name) out[name] = Math.round(little(b, at + 1, size, !!signed) * factor * 1000) / 1000;
    at += 1 + size;
  }
  return Object.keys(out).length ? out : null;
}

/** Decodes the standard Temperature Measurement characteristic (0x2A1C) to Celsius. */
export function decodeThermometer(b: Uint8Array): number | null {
  if (b.length < 5) return null;
  const mantissa = little(b, 1, 3, true);
  if (mantissa === 0x7fffff || mantissa === -0x800000) return null; // the standard's "not a number" codes
  const exponent = little(b, 4, 1, true);
  const value = mantissa * 10 ** exponent;
  return Math.round((b[0] & 1 ? ((value - 32) * 5) / 9 : value) * 100) / 100;
}

/** Tidies what a keyboard-mode ear tag reader types: "716 000000000123" becomes "716000000000123". */
export function cleanTag(text: string): string {
  const t = text.trim();
  const digits = t.replace(/[\s_-]/g, '');
  return /^\d{15}$/.test(digits) ? digits : t;
}

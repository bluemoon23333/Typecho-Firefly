export function parseLyrics(source) {
  const offset = Number(source.match(/^\s*\[offset:\s*([+-]?\d+)\]/im)?.[1] ?? 0) / 1000;
  const lines = [];
  for (const line of source.split(/\r?\n/)) {
    const stamps = [...line.matchAll(/\[(\d{1,3}):([0-5]?\d)(?:[.:](\d{1,3}))?\]/g)];
    if (!stamps.length) continue;
    const last = stamps.at(-1);
    const text = line.slice(last.index + last[0].length).replace(/<\d{1,3}:\d{1,2}(?:[.:]\d{1,3})?>/g, '').trim();
    if (!text) continue;
    for (const [, minutes, seconds, fraction = ''] of stamps) {
      const time = Number(minutes) * 60 + Number(seconds) + Number('0.' + fraction) + offset;
      lines.push({ time: Math.max(0, time), text });
    }
  }
  return lines.sort((a, b) => a.time - b.time);
}

export function lyricAt(lines, time) {
  let low = 0;
  let high = lines.length;
  while (low < high) {
    const middle = Math.floor((low + high) / 2);
    if (lines[middle].time <= time) low = middle + 1;
    else high = middle;
  }
  return low - 1;
}

export async function publicMusicText(url, limit, signal) {
  const response = await fetch(url, { signal, credentials: 'omit', referrerPolicy: 'no-referrer' });
  if (!response.ok || !response.body) throw new Error('Music response unavailable');
  const reader = response.body.getReader();
  const decoder = new TextDecoder();
  let size = 0;
  let text = '';
  try {
    while (true) {
      const { value, done } = await reader.read();
      if (done) return { text: text + decoder.decode(), url: response.url || url };
      size += value.byteLength;
      if (size > limit) {
        await reader.cancel();
        throw new Error('Music response too large');
      }
      text += decoder.decode(value, { stream: true });
    }
  } finally {
    reader.releaseLock();
  }
}

function publicUrl(value, base) {
  if (typeof value !== 'string' || !value.trim() || /[\x00-\x20\x7f\\]/.test(value.trim())) return '';
  try {
    const url = new URL(value.trim(), base);
    return ['https:', 'http:'].includes(url.protocol) && !url.username && !url.password ? url.href : '';
  } catch {
    return '';
  }
}

function metingUrl(template, values) {
  const str = template.replace(/:(server|type|id|auth|r)\b/g, (_, key) => encodeURIComponent(values[key] ?? ''));
  const result = new URL(str, location.href);
  if (values.auth && !template.includes(':auth')) result.searchParams.set('auth',values.auth);
  return result.href;
}

function tracksFrom(playlist, base, config) {
  if (!Array.isArray(playlist)) return null;
  const tracks = [];
  const seen = new Set();
  for (const row of playlist) {
    if (!row || typeof row !== 'object') continue;
    const url = publicUrl(row.url,base);
    if (!url || seen.has(url)) continue;
    seen.add(url);
    const primary = new URL(url);
    const server = primary.searchParams.get('server');
    const id = primary.searchParams.get('id');
    const alternates = [];
    if (server && id && primary.searchParams.get('type') === 'url') {
      for (const template of config.fallbacks) {
        if (!template.includes(':type') || !template.includes(':id')) continue;
        const alternate = metingUrl(template,{ server, type: 'url', id, r: Math.random() });
        if (alternate !== url && !alternates.includes(alternate)) alternates.push(alternate);
      }
    }
    const lyric = typeof row.lrc === 'string' ? row.lrc.trim() : '';
    const inline = /\[\d{1,3}:\d{1,2}(?:[.:]\d{1,3})?\]/.test(lyric);
    const label = (...values) => (values.find(value => typeof value === 'string' && value.trim()) || '').trim().slice(0,160);
    tracks.push({
      name: label(row.title,row.name) || id || String(tracks.length + 1),
      artist: label(row.author,row.artist),
      url, alternates,
      cover: publicUrl(row.pic,base) || publicUrl(row.cover,base),
      lrc: inline ? lyric.slice(0,131072) : '',
      lrcUrl: inline ? '' : publicUrl(lyric,base),
    });
    if (tracks.length === 200) break;
  }
  return tracks;
}

export async function loadMeting(config) {
  let empty = false;
  for (const template of new Set([config.api, ...config.fallbacks])) {
    const request = new AbortController();
    const timeout = setTimeout(() => request.abort(),3500);
    try {
      const endpoint = metingUrl(template,{ ...config, auth: template === config.api ? config.auth : '', r: Math.random() });
      const { text, url } = await publicMusicText(endpoint,2097152,request.signal);
      const tracks = tracksFrom(JSON.parse(text),url,config);
      if (tracks?.length) return { tracks };
      if (tracks) empty = true;
    } catch {
      // A failed provider does not prevent trying the configured fallback.
    } finally {
      clearTimeout(timeout);
    }
  }
  return { tracks: [], empty };
}

// Defensa en profundidad contra SSRF dentro del navegador: bloquea navegaciones
// de documento hacia hosts que resuelvan a IPs privadas/reservadas.
import dns from 'node:dns/promises';
import net from 'node:net';

function ipv4ToInt(ip) {
  return ip.split('.').reduce((acc, o) => (acc << 8) + parseInt(o, 10), 0) >>> 0;
}

function inCidr4(ip, cidr) {
  const [base, bits] = cidr.split('/');
  const mask = bits === '0' ? 0 : (~0 << (32 - parseInt(bits, 10))) >>> 0;
  return (ipv4ToInt(ip) & mask) === (ipv4ToInt(base) & mask);
}

const BLOCKED_V4 = [
  '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
  '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15',
  '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
];

export function isBlockedIp(ip) {
  if (net.isIPv4(ip)) return BLOCKED_V4.some((c) => inCidr4(ip, c));
  if (net.isIPv6(ip)) {
    const v = ip.toLowerCase();
    if (v === '::' || v === '::1') return true;
    if (v.startsWith('::ffff:')) return isBlockedIp(v.slice(7));
    if (/^f[cd]/.test(v)) return true; // fc00::/7
    if (/^fe[89ab]/.test(v)) return true; // fe80::/10
    if (v.startsWith('ff')) return true; // multicast
    return false;
  }
  return true;
}

// Devuelve null si está permitida, o un código de rechazo: 'blocked' | 'dns'
export async function checkUrl(rawUrl, allowPrivate = false) {
  let u;
  try {
    u = new URL(rawUrl);
  } catch {
    return 'blocked';
  }
  if (!['http:', 'https:'].includes(u.protocol)) return 'blocked';
  if (u.port && !['80', '443'].includes(u.port) && !allowPrivate) return 'blocked';
  if (allowPrivate) return null;
  const host = u.hostname.replace(/^\[|\]$/g, '');
  if (host === 'localhost' || host.endsWith('.localhost')) return 'blocked';
  let addrs;
  try {
    addrs = net.isIP(host) ? [{ address: host }] : await dns.lookup(host, { all: true });
  } catch {
    return 'dns';
  }
  if (!addrs.length) return 'dns';
  return addrs.some((a) => isBlockedIp(a.address)) ? 'blocked' : null;
}

export async function isUrlAllowed(rawUrl, allowPrivate = false) {
  return (await checkUrl(rawUrl, allowPrivate)) === null;
}

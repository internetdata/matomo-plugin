// The InternetData API, on 9001, at a path of its own for each Matomo that asks it, by the Matomo's host.
import { createServer } from 'node:http';

const signals = ['vpn', 'tor', 'relay', 'resproxy', 'dcproxy', 'mobproxy', 'ispproxy', 'pubproxy', 'hosting'];
const none = Object.fromEntries(signals.map((signal) => [`is_${signal}`, false]));
const paid = (more, location) => ({ ...none, ...more, location: { country: 'US', ...location } });
const known = {
    '185.65.134.1': {
        ...paid({ is_vpn: true, is_hosting: true }, { country: 'NL', region_code: 'NH', region: 'North Holland', city: 'Amsterdam', postal_code: '1012', latitude: 52.37403, longitude: 4.88969 }),
        asn: { asn: 39351, name: '31173 Services AB' }, company: { name: '31173 Services Netherlands' },
    },
    '171.25.193.25': paid({ is_tor: true }, { country: 'SE' }),
    '185.65.134.0': paid({ is_hosting: true }, { country: 'NL' }),
    '8.8.8.8': paid({}),
    '45.33.32.2': paid({ is_pubproxy: true }),
    '45.33.32.4': paid({ is_relay: true, is_hosting: true }),
    '45.33.32.5': paid({ is_hosting: true }),
    // As a free key's answer has it.
    '45.33.32.6': { is_tor: false, is_relay: false, location: { country: 'US' } },
};
const calls = [];

createServer((req, res) => {
    const [host, ip] = req.url.slice(1).split('/').map(decodeURIComponent);
    if (ip === 'calls') {
        res.end(JSON.stringify(calls.filter((call) => call.host === host)));
        return;
    }
    const more = Object.keys(req.headers).filter((name) => !['host', 'authorization', 'accept', 'user-agent', 'via', 'connection', 'accept-encoding'].includes(name));
    calls.push({ host: host, ip: ip, agent: req.headers['user-agent'], via: req.headers.via, more: more });
    const send = (status, body) => res.writeHead(status, { 'content-type': 'application/json' }).end(JSON.stringify(body));
    if (req.headers.authorization !== 'Bearer test-key') {
        send(401, { error: 'unknown key' });
    } else if (ip.startsWith('45.33.33.')) {
        send(429, { error: 'quota exceeded' });
    } else if (ip.startsWith('45.33.34.')) {
        res.setHeader('retry-after', '3');
        send(429, { error: 'slow down' });
    } else if (known[ip] === undefined) {
        send(500, { error: 'no answer just now' });
    } else {
        send(200, { ip: ip, ...known[ip] });
    }
}).listen(9001);

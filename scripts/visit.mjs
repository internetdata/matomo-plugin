// Tracks visits from addresses of its choosing, then reads what Matomo says of them.
import assert from 'node:assert/strict';

const [base, mode] = process.argv.slice(2);

async function api(method, params = {}, token = undefined) {
    const res = await fetch(`${base}/index.php`, {
        method: 'POST', body: new URLSearchParams({ module: 'API', method: method, format: 'json', ...(token === undefined ? {} : { token_auth: token }), ...params }),
    });
    const text = await res.text();
    try {
        return JSON.parse(text);
    } catch {
        throw new Error(`${method}: ${res.status} ${text.slice(0, 500)}`);
    }
}

const made = await api('UsersManager.createAppSpecificTokenAuth', { userLogin: 'admin', passwordConfirmation: 'internetdata', description: `test ${mode}` });
const token = made.value;
assert.ok(token, `no token: ${JSON.stringify(made)}`);
const ask = (method, params) => api(method, params, token);
// As the settings page saves them.
const save = (values) => ask('CorePluginsAdmin.setSystemSettings', {
    passwordConfirmation: 'internetdata',
    ...Object.fromEntries(Object.entries(values).flatMap(([name, value], i) => [[`settingValues[InternetData][${i}][name]`, name], [`settingValues[InternetData][${i}][value]`, value]])),
});
assert.match((await save({ source: 'api', apiKey: '\u201ctest-key\u201d' })).message, /character no key has/);
const saved = await save(mode === 'api' ? { source: 'api', apiKey: ' test-key ' } : { source: 'databases', databases: '/databases/' });
assert.notEqual(saved.result, 'error', saved.message);
const site = (await ask('SitesManager.addSite', { siteName: mode, urls: 'https://example.com' })).value;
await ask('UserCountry.setLocationProvider', { providerId: 'internetdata' });

// Matomo counts no visit of a program's.
const browser = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36';
let visitor = 0;
async function visit(ip, headers = {}, idsite = site) {
    const id = (++visitor).toString(16).padStart(16, '0');
    const res = await fetch(`${base}/matomo.php`, {
        method: 'POST', headers: { 'user-agent': browser, ...headers },
        body: new URLSearchParams({ idsite: idsite, rec: '1', action_name: 'Home', url: 'https://example.com/', _id: id, cip: ip, new_visit: '1', token_auth: token }),
    });
    assert.ok(res.ok, `matomo.php answered ${res.status}: ${(await res.text()).slice(0, 300)}`);
}
const calls = async () => (await fetch(`http://stand-in:9001/${new URL(base).hostname}/calls`)).json();
// A change of settings reaches the tracker by Matomo's cache, a moment later. Each source knows one of these addresses
// as a server's, and the other source doesn't.
for (let i = 0; ; i++) {
    await visit(mode === 'api' ? '185.65.134.0' : '185.65.134.2', {}, '1');
    const newest = { idSite: '1', period: 'day', date: 'today', filter_limit: 1 };
    const [last] = await ask('Live.getLastVisitsDetails', newest);
    if (last.connectionType === 'hosting') {
        break;
    }
    assert.ok(i < 30, `the tracker never took the new settings: ${last.visitIp} is ${last.connectionType} in `
        + `${last.countryCode}, and the API was asked for ${(await calls()).slice(-5).map((call) => call.ip)}`);
    await new Promise((resolve) => setTimeout(resolve, 1000));
}
const before = (await calls()).length;

await visit('185.65.134.1', { via: '1.1 proxy.corp.example' });
await visit('::ffff:185.65.134.1');
await visit('171.25.193.25');
await visit('8.8.8.8');
await visit('45.33.32.2');
await visit('45.33.32.4');
await visit('45.33.32.5');
await visit('10.0.0.1');
if (mode === 'api') {
    await visit('45.33.32.6');
}

assert.equal((await calls()).slice(before).filter((call) => call.ip === '185.65.134.1').length, mode === 'api' ? 1 : 0, 'one address, one lookup');

const period = { idSite: site, period: 'day', date: 'today' };
const row = (rows) => Object.fromEntries(rows.map((one) => [one.label, one.nb_visits]));
const types = await ask('InternetData.getConnectionType', period);
assert.deepEqual(row(types), { VPN: 2, Tor: 1, Direct: 1, Proxy: 1, 'Privacy relay': 1, 'Server or cloud': 1, Unknown: mode === 'api' ? 2 : 1 });
assert.equal(types.find((one) => one.label === 'VPN').segment, 'connectionType==vpn');
const countries = row(await ask('UserCountry.getCountry', period));
assert.deepEqual([countries.Netherlands, countries.Sweden, countries['United States'] >= 4], [2, 1, true], JSON.stringify(countries));
const cities = row(await ask('UserCountry.getCity', period));
assert.equal(cities['Amsterdam, Noord-Holland, Netherlands'], 2, JSON.stringify(cities));

// The segment, for any report.
const segment = async (value) => (await ask('VisitsSummary.getVisits', { ...period, segment: value })).value;
assert.deepEqual([await segment('connectionType==vpn'), await segment('connectionType==vpn,connectionType==tor'), await segment('connectionType!=direct;connectionType!=')], [2, 3, 6]);

const visits = await ask('Live.getLastVisitsDetails', { ...period, filter_limit: 20 });
const vpn = visits.find((one) => one.visitIp === '185.65.134.1');
assert.deepEqual([vpn.connectionType, vpn.connectionTypeName, vpn.countryCode, vpn.region, vpn.city, Number(vpn.latitude)], ['vpn', 'VPN', 'nl', 'Noord-Holland', 'Amsterdam', 52.37]);

const located = await ask('UserCountry.getLocationFromIP', { ip: '185.65.134.1', provider: 'internetdata' });
assert.deepEqual([located.country_code.toLowerCase(), located.city_name, located.isp, located.org], ['nl', 'Amsterdam', '31173 Services AB', '31173 Services Netherlands']);

// Where the privacy settings leave a visit only its network, no connection type is guessed from that.
const privacy = (on) => ask('PrivacyManager.setAnonymizeIpSettings', {
    anonymizeIPEnable: on, ipAddressMaskLength: '1', useAnonymizedIpForVisitEnrichment: on, passwordConfirmation: 'internetdata',
});
const set = await privacy('1');
assert.notEqual(set.result, 'error', set.message);
await visit('185.65.134.1');
await privacy('0');
const masked = (await ask('Live.getLastVisitsDetails', { ...period, filter_limit: 1 }))[0];
assert.deepEqual([masked.visitIp, masked.connectionType, masked.countryCode], ['185.65.134.0', null, 'nl']);

const asked = (await calls()).slice(before);
if (mode === 'databases') {
    assert.equal(asked.length, 0, 'an address left the server');
} else {
    assert.ok(asked.every((call) => call.agent === 'internetdata-matomo/1.0.0' && call.more.length === 0), JSON.stringify(asked[0]));
    assert.ok(asked.every((call) => !/corp/.test(call.via ?? '')), 'a visitor\'s Via went along');
    assert.ok(asked.every((call) => call.ip !== '10.0.0.1'));
}

if (mode === 'api') {
    // Asked to wait, no other address is looked up until then. Then three that fail in a row do the same.
    const since = async (count) => (await calls()).slice(count).map((call) => call.ip);
    let count = (await calls()).length;
    await visit('45.33.34.1');
    await visit('45.33.34.2');
    assert.deepEqual(await since(count), ['45.33.34.1']);
    await new Promise((resolve) => setTimeout(resolve, 4000));
    count = (await calls()).length;
    for (const last of [1, 2, 3, 4]) {
        await visit(`45.33.33.${last}`);
    }
    // The wait asked for above was a failure too.
    assert.deepEqual(await since(count), ['45.33.33.1', '45.33.33.2']);
}
console.log(`ok ${mode}: ${visits.length} visits`);

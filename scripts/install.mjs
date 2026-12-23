// Takes a fresh Matomo through its own installer, as a person would click through it.
import assert from 'node:assert/strict';

const [base, database] = process.argv.slice(2);
let cookie = '';

async function step(action, form) {
    const res = await fetch(`${base}/index.php?module=Installation&action=${action}`, {
        method: form === undefined ? 'GET' : 'POST', redirect: 'manual', headers: { cookie: cookie },
        ...(form === undefined ? {} : { body: new URLSearchParams(form) }),
    });
    for (const set of res.headers.getSetCookie()) {
        cookie = [...cookie.split('; ').filter((one) => one !== '' && !one.startsWith(`${set.split('=')[0]}=`)), set.split(';')[0]].join('; ');
    }
    const text = await res.text();
    assert.ok(res.status < 400, `${action}: ${res.status} ${text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').slice(0, 400)}`);
    return { to: res.headers.get('location') ?? '', text: text };
}

for (let i = 0; ; i++) {
    const res = await fetch(`${base}/index.php`).catch(() => undefined);
    if (res !== undefined && /Installation|installation/.test(await res.text())) {
        break;
    }
    assert.ok(i < 120, 'Matomo never answered');
    await new Promise((resolve) => setTimeout(resolve, 1000));
}
await step('welcome');
await step('systemCheck');
await step('databaseSetup');
const setup = await step('databaseSetup', {
    host: database, username: 'root', password: 'root', dbname: `matomo_${new URL(base).hostname.replace(/\W/g, '_')}`, tables_prefix: '', adapter: 'PDO\\MYSQL', schema: 'Mariadb', submit: 'Next',
});
assert.match(setup.to, /tablesCreation/, setup.text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').slice(0, 600));
await step('tablesCreation');
const user = await step('setupSuperUser', { login: 'admin', password: 'internetdata', password_bis: 'internetdata', email: 'admin@example.com', submit: 'Next' });
assert.match(user.to, /firstWebsiteSetup/, user.text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').slice(0, 600));
const site = await step('firstWebsiteSetup', { siteName: 'Example', url: 'https://example.com', timezone: 'UTC', ecommerce: '0', submit: 'Next' });
assert.match(site.to, /trackingCode/, site.text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').slice(0, 600));
await step(`trackingCode&site_idSite=1&site_name=Example`);
await step('finished&site_idSite=1&site_name=Example', { setup_geoip2: '0', do_not_track: '0', anonymise_ip: '0', submit: 'Continue' });
console.log('installed');

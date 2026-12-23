# [<img src="https://s3.internetdata.io/internetdata-public/brand/mark.svg" alt="InternetData" height="28"/>](https://internetdata.io/?utm_source=readme&utm_medium=referral&utm_campaign=matomo-plugin) InternetData for Matomo

[![release](https://img.shields.io/github/v/release/internetdata/matomo-plugin)](CHANGELOG.md)
[![license](https://img.shields.io/github/license/internetdata/matomo-plugin)](LICENSE)

## Description

The official [InternetData](https://internetdata.io/?utm_source=readme&utm_medium=referral&utm_campaign=matomo-plugin) plugin for [Matomo](https://matomo.org). It tells Matomo where each visitor is, and how they came: directly, through a VPN, a proxy, Tor or a privacy relay, or from a server at a hosting or cloud provider.

- **A location provider** for Matomo's own reports: the country, region and city, and the network and company behind the address.
- **A Connection type report** under **Visitors** > **Locations**, with each visit counted once.
- **A segment**, `connectionType`, for every other report. `connectionType!=hosting` leaves out visits from servers, and `connectionType==vpn` shows only those through a VPN.
- **A line in the visits log** for a visit that didn't come directly.

![The Connection type report](https://raw.githubusercontent.com/internetdata/matomo-plugin/main/screenshots/Connection_types.png)

Answers come from the InternetData API, or from its databases on your own server, where no visitor's address leaves it.

## Getting Started

1. In Matomo, open **Administration** > **Marketplace**, install **InternetData** and activate it. If the Marketplace doesn't show it yet, run `git clone https://github.com/internetdata/matomo-plugin plugins/InternetData` in Matomo's folder, then activate it under **Administration** > **Plugins**. Matomo then asks to upgrade its database, which adds one column to the visits table. On a large Matomo, run `./console core:update` for that instead.
2. Create a free API key, with no card, in the [InternetData console](https://app.internetdata.io/?utm_source=readme&utm_medium=referral&utm_campaign=matomo-plugin).
3. Open **Administration** > **System** > **General settings**, go to **InternetData**, add the key and save.
4. Open **System** > **Geolocation**, choose **InternetData** and save.

The connection type works from step 3, whichever location provider you choose. It takes Matomo 5 or 6.

### From your own server

To keep every address on your server, choose **InternetData's databases** in the settings. The plugin reads each InternetData database it finds in `/var/lib/internetdata`, whatever the file is called, or in the folder you name there. Pick one outside Matomo's own, so that your web server can't hand the files out.

| Database | Answers |
| --- | --- |
| IP Country | The country |
| IP Geolocation | The country, region, city, postal code and coordinates |
| IP ASN, IP Company | The network and the company, in Matomo's ISP and organization fields |
| VPN IP, Tor IP, Relay IP, Hosting IP | The connection type |
| Residential, Mobile, Datacenter, ISP and Public Proxy IP | The connection type |

A free key downloads the open ones, IP Country, IP ASN, Tor IP and Relay IP among them, and the others take a [database license](https://internetdata.io/databases?utm_source=readme&utm_medium=referral&utm_campaign=matomo-plugin). Turn on **Download databases** under the key's **Permissions** in the console, then run this daily, for each one you hold:

```bash
mkdir -p /var/lib/internetdata && cd /var/lib/internetdata
for id in ip_country_v1 ip_asn_v1 tor_ip_v1 relay_ip_v1; do
  curl -fsSL -o "$id.tmp" \
    "https://internetdata.io/api/v2/database/download?id=$id&format=mmdb&apikey=$INTERNETDATA_API_KEY" &&
    mv "$id.tmp" "$id.mmdb"
done
```

## Connection types

| Type | `connectionType` | A visit through | Answered by the API on |
| --- | --- | --- | --- |
| Tor | `tor` | Any Tor node | a free key |
| Privacy relay | `relay` | iCloud Private Relay and company web gateways | a free key |
| VPN | `vpn` | A commercial or self-hosted VPN | a paid plan |
| Server or cloud | `hosting` | An address at a hosting or cloud provider | a paid plan |
| Proxy | `proxy` | A public, residential, mobile, datacenter or ISP proxy | a paid plan that includes it |
| Direct | `direct` | None of the ones your plan or databases answer | a paid plan |

Each visit gets the first that holds of Tor, VPN, proxy, relay and server, so a VPN on a cloud server is a VPN. A visit is **Unknown** where VPNs or Tor aren't answered, and where it came before the plugin did. On a free key that is everyone but Tor and relay visitors. The [pricing page](https://internetdata.io/pricing?utm_source=readme&utm_medium=referral&utm_campaign=matomo-plugin) says which plan answers what, at the volume you need.

## Privacy

With the API, each new visitor's IP address goes to `https://api.internetdata.io`, with your key and Matomo's version, and nothing else. The answer is kept for a day in Matomo's database, under a hash of the address. With the databases, nothing leaves your server.

The plugin follows Matomo's privacy settings. If you have Matomo use the anonymized IP address when it enriches visits, a location is found from that, and the connection type stays Unknown: VPNs and Tor nodes are single addresses.

## Failures

Visits are always tracked. If the API doesn't answer in three seconds, or your quota is used up, a visit has no connection type, and Matomo falls back to the visitor's browser language for the country, as it does for any location provider. After three failures in a row, lookups rest for half a minute, and when the API asks for a wait they rest that long.

To locate visits from before you chose InternetData, run Matomo's own `./console usercountry:attribute 2026-12-01,2026-12-31`. It fills in locations, and not the connection type. It stops at the first lookup that fails, so that no visit loses the country it has, and you can run it again later.

## Development

`bash scripts/e2e.sh` installs two releases of Matomo in Docker, tracks visits in each and reads its reports. `scripts/testdata.sh` writes the small databases in `testdata/` with the [`mmdb`](https://github.com/internetdata/mmdb) command.

## Other Libraries

There are official InternetData client libraries available for many languages including PHP, Python, Go, Java, and Ruby. See our GitHub at https://github.com/internetdata for more.

## About InternetData

Geolocation, anonymity, ownership, network, service and domain data for any IP address, AS or domain, by API or as databases you download.

[<picture><source media="(prefers-color-scheme: dark)" srcset="https://s3.internetdata.io/internetdata-public/brand/logo-dark.svg"><img src="https://s3.internetdata.io/internetdata-public/brand/logo.svg" alt="InternetData" height="40"/></picture>](https://internetdata.io/?utm_source=readme&utm_medium=referral&utm_campaign=matomo-plugin)

## License

This project is licensed under the [MIT License](LICENSE).

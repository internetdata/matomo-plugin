#!/bin/bash
# Writes testdata/, a small copy of InternetData databases, with the mmdb command-line tool
# (https://github.com/internetdata/mmdb): bash scripts/testdata.sh
set -euo pipefail
cd "$(dirname "$0")/../testdata"

build() {
    mmdb import --no-network --size 24 /dev/stdin "$1.mmdb" --csv > /dev/null
}

build ip_country_v1 <<'CSV'
network,country,country_name
185.65.134.0/24,NL,The Netherlands
8.8.8.0/24,US,United States
171.25.193.0/24,SE,Sweden
45.33.32.0/24,US,United States
CSV
build ip_geolocation_v1 <<'CSV'
network,country,region_code,region,city,postal_code,latitude,longitude
185.65.134.0/24,NL,NH,North Holland,Amsterdam,1012,52.37403,4.88969
CSV
build ip_asn_v1 <<'CSV'
network,asn,name,type
185.65.134.0/24,39351,31173 Services AB,hosting
CSV
build ip_company_v1 <<'CSV'
network,name,domain
185.65.134.0/24,31173 Services Netherlands,31173.se
CSV
build vpn_ip_v1 <<'CSV'
network,provider,confidence
185.65.134.1/32,mullvad,high
CSV
build tor_ip_v1 <<'CSV'
network,confidence
171.25.193.25/32,high
CSV
build relay_ip_v1 <<'CSV'
network,provider,confidence
45.33.32.4/32,icloud_private_relay,high
CSV
build hosting_ip_v1 <<'CSV'
network,confidence
185.65.134.0/24,medium
45.33.32.4/31,high
CSV
build pubproxy_ip_7d_v1 <<'CSV'
network,exit,entry
45.33.32.2/32,true,false
45.33.32.3/32,false,true
CSV
# A sample left beside the whole database, which counts for nothing, and a database damaged in its tree.
build vpn_ip_v1.sample <<'CSV'
network,provider,confidence
203.0.113.1/32,mullvad,high
CSV
build mobproxy_ip_30d_v1 <<'CSV'
network,confidence
203.0.113.1/32,high
CSV
head -c 600 /dev/zero | tr '\0' '\377' | dd of=mobproxy_ip_30d_v1.mmdb conv=notrunc status=none

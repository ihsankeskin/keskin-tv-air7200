#!/bin/sh
# KESKIN TV Persistent Startup Hook (Air 7200)
# 0. Allow Opera 9.80/12 Cross-Network requests from tv.dijinova.net -> 127.0.0.1:8899 (USB, PVR & Telemetry)
for ini in /var/opera/.opera/opera.ini /var/opera/.opera/opera_no_cert_store.ini; do
  if [ -f "$ini" ] && ! grep -q "Allow Cross Network Navigation" "$ini"; then
    sed -i "/^\[Network\]/a Allow Cross Network Navigation=1" "$ini" 2>/dev/null
  fi
done
# 1. Attach 1.5 GiB mtd9 (ubi4) and mount expanded volumes
if [ ! -e /dev/ubi4 ]; then
  ubiattach -m 9 -d 4 >/dev/null 2>&1
fi
if [ -e /dev/ubi4_0 ] && ! mount | grep -q "ubi4:storage_big"; then
  mount -t ubifs ubi4:storage_big /mnt/storage >/dev/null 2>&1
fi
if [ -e /dev/ubi4_1 ] && ! mount | grep -q "ubi4:ttnet_big"; then
  mount -t ubifs ubi4:ttnet_big /ttnet >/dev/null 2>&1
fi
mkdir -p /ttnet/pvr
if [ -e /dev/ubi4_2 ] && ! mount | grep -q "ubi4:pvr"; then
  mount -t ubifs ubi4:pvr /ttnet/pvr >/dev/null 2>&1
fi
# 2. Start zero-CPU live hardware telemetry, USB & PVR responder on port 8899
if [ -x /ttnet/sysstats.sh ]; then
  killall tcpsvd 2>/dev/null
  tcpsvd 0.0.0.0 8899 /ttnet/sysstats.sh >/dev/null 2>&1 &
fi
# 3. Start Dropbear SSH server on port 22
if [ -x /ttnet/bin/dropbear ] && [ -f /ttnet/etc/dropbear/rsa_key ]; then
  killall dropbear 2>/dev/null
  /ttnet/bin/dropbear -B -r /ttnet/etc/dropbear/rsa_key -p 22 >/dev/null 2>&1
fi
# 4. Stop unused TTNET TR-069 remote management agent to free RAM/CPU
(sleep 15; killall agent 2>/dev/null; sleep 20; killall agent 2>/dev/null) >/dev/null 2>&1 &

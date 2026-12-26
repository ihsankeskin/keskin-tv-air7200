#!/bin/sh
read req
range_hdr=""
while read hdr; do
  hdr=$(printf "%s" "$hdr" | tr -d "\r")
  [ -z "$hdr" ] && break
  case "$hdr" in
    Range:*|range:*|RANGE:*)
      range_hdr=$(printf "%s" "$hdr" | sed "s/^[^:]*:[[:space:]]*//")
      ;;
  esac
done

uri=$(printf "%s" "$req" | awk "{print \$2}")
path_only=${uri%%\?*}
qs=""
case "$uri" in
  *\?*) qs=${uri#*\?} ;;
esac

urldecode() {
  printf "%s" "$1" | awk '{
    s = $0; gsub(/\+/, " ", s); out = ""; i = 1; n = length(s);
    while (i <= n) {
      c = substr(s, i, 1);
      if (c == "%" && i + 2 <= n) {
        hx = toupper(substr(s, i + 1, 2));
        if (hx ~ /^[0-9A-F][0-9A-F]$/) {
          d1 = index("0123456789ABCDEF", substr(hx, 1, 1)) - 1;
          d2 = index("0123456789ABCDEF", substr(hx, 2, 1)) - 1;
          out = out sprintf("%c", d1 * 16 + d2);
          i += 3; continue;
        }
      }
      out = out c; i++;
    }
    printf "%s", out;
  }'
}

json_esc() {
  printf "%s" "$1" | sed 's/\\/\\\\/g; s/"/\\"/g' | tr "\n\r\t" "   "
}

get_qparam() {
  raw=$(printf "%s" "$qs" | awk -F"&" -v k="$1" '{
    for (i=1; i<=NF; i++) {
      if (index($i, k "=") == 1) { print substr($i, length(k) + 2); exit; }
    }
  }')
  urldecode "$raw"
}

send_json() {
  body="$1"
  cb=$(get_qparam "cb")
  [ -z "$cb" ] && cb=$(get_qparam "callback")
  cb=$(printf "%s" "$cb" | sed 's/[^A-Za-z0-9_.]//g')
  if [ -n "$cb" ]; then
    out="${cb}(${body});"
    clen=$(printf "%s" "$out" | wc -c | tr -d " ")
    printf "HTTP/1.1 200 OK\r\nContent-Type: application/javascript; charset=utf-8\r\nContent-Length: %s\r\nAccess-Control-Allow-Origin: *\r\nCache-Control: no-cache\r\nConnection: close\r\n\r\n%s" "$clen" "$out"
  else
    clen=$(printf "%s" "$body" | wc -c | tr -d " ")
    printf "HTTP/1.1 200 OK\r\nContent-Type: application/json; charset=utf-8\r\nContent-Length: %s\r\nAccess-Control-Allow-Origin: *\r\nCache-Control: no-cache\r\nConnection: close\r\n\r\n%s" "$clen" "$body"
  fi
}

auto_mount_usb() {
  for dev in /dev/sd[a-z][0-9]*; do
    [ -b "$dev" ] || continue
    grep -q "^${dev} " /proc/mounts && continue
    bn=$(basename "$dev")
    mp="/tmp/usb_${bn}"
    mkdir -p "$mp" 2>/dev/null
    mount -o iocharset=utf8 "$dev" "$mp" 2>/dev/null || \
    mount -t vfat "$dev" "$mp" 2>/dev/null || \
    mount -t ntfs -o ro "$dev" "$mp" 2>/dev/null || \
    mount -o ro "$dev" "$mp" 2>/dev/null || \
    rmdir "$mp" 2>/dev/null
  done
  for dev in /dev/sd[a-z]; do
    [ -b "$dev" ] || continue
    ls "${dev}"[0-9]* >/dev/null 2>&1 && continue
    grep -q "^${dev} " /proc/mounts && continue
    bn=$(basename "$dev")
    mp="/tmp/usb_${bn}"
    mkdir -p "$mp" 2>/dev/null
    mount -o iocharset=utf8 "$dev" "$mp" 2>/dev/null || \
    mount -t vfat "$dev" "$mp" 2>/dev/null || \
    mount -t ntfs -o ro "$dev" "$mp" 2>/dev/null || \
    mount -o ro "$dev" "$mp" 2>/dev/null || \
    rmdir "$mp" 2>/dev/null
  done
}

is_allowed_path() {
  p="$1"
  [ -z "$p" ] && return 1
  case "$p" in *..*) return 1 ;; esac
  case "$p" in
    /tmp/usb_*|/mnt/usb*|/media/*|/ttnet/pvr|/ttnet/pvr/*) return 0 ;;
  esac
  for mp in $(awk '$1 ~ /^\/dev\/sd/ {print $2}' /proc/mounts); do
    case "$p" in
      "$mp"|"$mp"/*) return 0 ;;
    esac
  done
  return 1
}

PVR_STATE="/tmp/pvr_rec.state"

if [ "$path_only" = "/pvr/start" ]; then
  rec_url=$(get_qparam "url")
  rec_name=$(get_qparam "name")
  rec_dest=$(get_qparam "dest")
  if [ -z "$rec_url" ]; then
    send_json "{\"ok\":false,\"error\":\"URL eksik\"}"
    exit 0
  fi
  if [ -f "$PVR_STATE" ]; then
    . "$PVR_STATE"
    [ -n "$PVR_PID" ] && kill "$PVR_PID" 2>/dev/null
    rm -f "$PVR_STATE"
  fi
  auto_mount_usb
  target_dir="/ttnet/pvr"
  dest_lbl="Dahili PVR"
  if [ "$rec_dest" != "pvr" ]; then
    usb_mp=$(awk '$1 ~ /^\/dev\/sd/ && $4 ~ /rw/ {print $2; exit}' /proc/mounts)
    if [ -n "$usb_mp" ] && [ -w "$usb_mp" ]; then
      mkdir -p "${usb_mp}/PVR" 2>/dev/null
      if [ -d "${usb_mp}/PVR" ] && [ -w "${usb_mp}/PVR" ]; then
        target_dir="${usb_mp}/PVR"
        dest_lbl="USB Bellek"
      fi
    fi
  fi
  mkdir -p "$target_dir" 2>/dev/null
  safe_nm=$(printf "%s" "${rec_name:-Kanal}" | tr -cd "A-Za-z0-9_-" | cut -c1-28)
  [ -z "$safe_nm" ] && safe_nm="Yayin"
  ts=$(date +%Y%m%d_%H%M%S)
  out_file="${target_dir}/REC_${ts}_${safe_nm}.ts"
  /usr/local/bin/curl -sL --max-time 14400 "$rec_url" -o "$out_file" >/dev/null 2>&1 &
  rec_pid=$!
  now_s=$(date +%s)
  {
    echo "PVR_PID=$rec_pid"
    echo "PVR_FILE=\"$out_file\""
    echo "PVR_NAME=\"$(json_esc "${rec_name:-Yayin}")\""
    echo "PVR_DEST=\"$dest_lbl\""
    echo "PVR_START=$now_s"
  } > "$PVR_STATE"
  send_json "{\"ok\":true,\"recording\":true,\"pid\":${rec_pid},\"file\":\"$(json_esc "$out_file")\",\"name\":\"$(json_esc "${rec_name:-Yayin}")\",\"dest\":\"${dest_lbl}\",\"elapsed\":0,\"size\":0}"
  exit 0
fi

if [ "$path_only" = "/pvr/stop" ]; then
  fsize=0
  fname=""
  if [ -f "$PVR_STATE" ]; then
    . "$PVR_STATE"
    [ -n "$PVR_PID" ] && kill "$PVR_PID" 2>/dev/null
    [ -n "$PVR_FILE" ] && [ -f "$PVR_FILE" ] && fsize=$(stat -c %s "$PVR_FILE" 2>/dev/null || echo 0)
    fname="$PVR_FILE"
    rm -f "$PVR_STATE"
  fi
  send_json "{\"ok\":true,\"recording\":false,\"file\":\"$(json_esc "$fname")\",\"size\":${fsize:-0}}"
  exit 0
fi

if [ "$path_only" = "/pvr/status" ]; then
  if [ -f "$PVR_STATE" ]; then
    . "$PVR_STATE"
    if [ -n "$PVR_PID" ] && kill -0 "$PVR_PID" 2>/dev/null; then
      fsize=0
      [ -n "$PVR_FILE" ] && [ -f "$PVR_FILE" ] && fsize=$(stat -c %s "$PVR_FILE" 2>/dev/null || echo 0)
      now_s=$(date +%s)
      el=$((now_s - ${PVR_START:-$now_s}))
      [ "$el" -lt 0 ] && el=0
      send_json "{\"ok\":true,\"recording\":true,\"pid\":${PVR_PID},\"file\":\"$(json_esc "$PVR_FILE")\",\"name\":\"$(json_esc "$PVR_NAME")\",\"dest\":\"$(json_esc "$PVR_DEST")\",\"elapsed\":${el},\"size\":${fsize:-0}}"
      exit 0
    else
      rm -f "$PVR_STATE"
    fi
  fi
  send_json "{\"ok\":true,\"recording\":false,\"elapsed\":0,\"size\":0}"
  exit 0
fi

if [ "$path_only" = "/usb/file" ]; then
  fpath=$(get_qparam "path")
  if ! is_allowed_path "$fpath" || [ ! -f "$fpath" ]; then
    printf "HTTP/1.1 404 Not Found\r\nAccess-Control-Allow-Origin: *\r\nContent-Length: 9\r\nConnection: close\r\n\r\nNot Found"
    exit 0
  fi
  fsize=$(stat -c %s "$fpath" 2>/dev/null)
  [ -z "$fsize" ] && fsize=0
  ext=$(printf "%s" "${fpath##*.}" | tr "A-Z" "a-z")
  case "$ext" in
    mp4|m4v) ctype="video/mp4" ;;
    mkv) ctype="video/x-matroska" ;;
    avi) ctype="video/x-msvideo" ;;
    ts|m2ts|mts) ctype="video/mp2t" ;;
    mov) ctype="video/quicktime" ;;
    mpg|mpeg) ctype="video/mpeg" ;;
    flv) ctype="video/x-flv" ;;
    wmv) ctype="video/x-ms-wmv" ;;
    webm) ctype="video/webm" ;;
    mp3) ctype="audio/mpeg" ;;
    aac|m4a) ctype="audio/mp4" ;;
    wav) ctype="audio/wav" ;;
    flac) ctype="audio/flac" ;;
    ogg) ctype="audio/ogg" ;;
    jpg|jpeg) ctype="image/jpeg" ;;
    png) ctype="image/png" ;;
    gif) ctype="image/gif" ;;
    bmp) ctype="image/bmp" ;;
    *) ctype="application/octet-stream" ;;
  esac
  if [ -n "$range_hdr" ] && [ "$fsize" -gt 0 ]; then
    spec=${range_hdr#bytes=}
    spec=${spec%%,*}
    rstart=${spec%-*}
    rend=${spec#*-}
    [ -z "$rstart" ] && rstart=0
    [ -z "$rend" ] && rend=$((fsize - 1))
    [ "$rend" -ge "$fsize" ] && rend=$((fsize - 1))
    if [ "$rstart" -ge "$fsize" ] || [ "$rstart" -gt "$rend" ]; then
      printf "HTTP/1.1 416 Range Not Satisfiable\r\nContent-Range: bytes */%s\r\nConnection: close\r\n\r\n" "$fsize"
      exit 0
    fi
    clen=$((rend - rstart + 1))
    printf "HTTP/1.1 206 Partial Content\r\nContent-Type: %s\r\nContent-Length: %s\r\nContent-Range: bytes %s-%s/%s\r\nAccept-Ranges: bytes\r\nAccess-Control-Allow-Origin: *\r\nConnection: close\r\n\r\n" \
      "$ctype" "$clen" "$rstart" "$rend" "$fsize"
    tail -c +$((rstart + 1)) "$fpath" 2>/dev/null | head -c "$clen" 2>/dev/null
  else
    printf "HTTP/1.1 200 OK\r\nContent-Type: %s\r\nContent-Length: %s\r\nAccept-Ranges: bytes\r\nAccess-Control-Allow-Origin: *\r\nConnection: close\r\n\r\n" \
      "$ctype" "$fsize"
    cat "$fpath" 2>/dev/null
  fi
  exit 0
fi

if [ "$path_only" = "/usb/list" ]; then
  auto_mount_usb
  drives_json=""
  dsep=""
  for line in $(awk '$1 ~ /^\/dev\/sd/ {print $1 "|" $2}' /proc/mounts); do
    dev=${line%%|*}
    mp=${line#*|}
    bn=$(basename "$dev")
    dinfo=$(df -h "$mp" 2>/dev/null | tail -n 1 | awk '{print $(NF-4)" / "$(NF-2)" bos ("$(NF-1)")"}')
    drives_json="${drives_json}${dsep}{\"name\":\"USB Bellek (${bn})\",\"dev\":\"$(json_esc "$dev")\",\"path\":\"$(json_esc "$mp")\",\"info\":\"$(json_esc "$dinfo")\",\"is_usb\":true}"
    dsep=","
  done
  if [ -d /ttnet/pvr ] && mount | grep -q "/ttnet/pvr"; then
    pinfo=$(df -h /ttnet/pvr 2>/dev/null | tail -n 1 | awk '{print $(NF-4)" / "$(NF-2)" bos ("$(NF-1)")"}')
    drives_json="${drives_json}${dsep}{\"name\":\"Dahili Depolama (PVR)\",\"dev\":\"ubi4:pvr\",\"path\":\"/ttnet/pvr\",\"info\":\"$(json_esc "$pinfo")\",\"is_usb\":false}"
    dsep=","
  fi
  req_path=$(get_qparam "path")
  items_json=""
  isep=""
  cwd_out=""
  if [ -n "$req_path" ] && is_allowed_path "$req_path" && [ -d "$req_path" ]; then
    cwd_out="$req_path"
    for f in "$req_path"/*; do
      [ -e "$f" ] || continue
      [ -d "$f" ] || continue
      bn=$(basename "$f")
      case "$bn" in .*) continue ;; esac
      items_json="${items_json}${isep}{\"name\":\"$(json_esc "$bn")\",\"path\":\"$(json_esc "$f")\",\"type\":\"dir\",\"ext\":\"\",\"size\":0}"
      isep=","
    done
    for f in "$req_path"/*; do
      [ -e "$f" ] || continue
      [ -f "$f" ] || continue
      bn=$(basename "$f")
      case "$bn" in .*) continue ;; esac
      ext=$(printf "%s" "${bn##*.}" | tr "A-Z" "a-z")
      [ "$ext" = "$bn" ] && ext=""
      case "$ext" in
        mp4|mkv|avi|ts|m2ts|mts|mov|mpg|mpeg|flv|wmv|m4v|webm) ftype="video" ;;
        mp3|aac|m4a|wav|flac|ogg|wma) ftype="audio" ;;
        jpg|jpeg|png|gif|bmp) ftype="image" ;;
        *) ftype="other" ;;
      esac
      fsz=$(stat -c %s "$f" 2>/dev/null)
      [ -z "$fsz" ] && fsz=0
      items_json="${items_json}${isep}{\"name\":\"$(json_esc "$bn")\",\"path\":\"$(json_esc "$f")\",\"type\":\"${ftype}\",\"ext\":\"${ext}\",\"size\":${fsz}}"
      isep=","
    done
  fi
  body="{\"ok\":true,\"cwd\":\"$(json_esc "$cwd_out")\",\"drives\":[${drives_json}],\"items\":[${items_json}]}"
  send_json "$body"
  exit 0
fi

read c u n sy id io ir si rest < /proc/stat
tot=$((u + n + sy + id + io + ir + si))
idle=$((id + io))
cpu_pct=0
if [ -f /tmp/cpu_prev ]; then
  read pt pi < /tmp/cpu_prev
  dt=$((tot - pt))
  di=$((idle - pi))
  if [ "$dt" -gt 0 ]; then
    cpu_pct=$(( (dt - di) * 100 / dt ))
  fi
fi
echo "$tot $idle" > /tmp/cpu_prev
read l1 l5 l15 rest < /proc/loadavg

mt=$(awk '/^MemTotal:/{print $2}' /proc/meminfo)
mf=$(awk '/^MemFree:/{print $2}' /proc/meminfo)
mb=$(awk '/^Buffers:/{print $2}' /proc/meminfo)
mc=$(awk '/^Cached:/{print $2}' /proc/meminfo)
avail=$((mf + mb + mc))
used=$((mt - avail))
ram_pct=$(( used * 100 / mt ))
ram_tot_mb=$(( mt / 1024 ))
ram_used_mb=$(( used / 1024 ))
ram_free_mb=$(( avail / 1024 ))

read up_raw rest < /proc/uptime
up_sec=${up_raw%%.*}
dns=$(awk '/^nameserver/{printf "%s%s", sep, $2; sep=", "}' /var/resolv.conf)

tt_info=$(df -h /ttnet 2>/dev/null | tail -n 1 | awk '{print $(NF-4)" toplam / "$(NF-2)" bos ("$(NF-1)")"}')
st_info=$(df -h /mnt/storage 2>/dev/null | tail -n 1 | awk '{print $(NF-4)" toplam / "$(NF-2)" bos ("$(NF-1)")"}')
if mount | grep -q "/ttnet/pvr"; then
  pvr_info=$(df -h /ttnet/pvr 2>/dev/null | tail -n 1 | awk '{print $(NF-4)" toplam / "$(NF-2)" bos ("$(NF-1)")"}')
  pvr_ok=1
else
  pvr_info="Hazirlaniyor..."
  pvr_ok=0
fi

chip_id=$(cat /sys/devices/platform/brcmstb/chip_id 2>/dev/null | tr -d "\r\n")
chip_rev=$(cat /sys/devices/platform/brcmstb/chip_rev 2>/dev/null | tr -d "\r\n")
cpu_khz=$(cat /sys/devices/platform/brcmstb/cpu_khz 2>/dev/null | tr -d "\r\n")
cpu_mhz=$(( ${cpu_khz:-594000} / 1000 ))
av_mb=$(awk '/Reserved Av/{printf "%d", $4/1048576}' /proc/bcmdriver/meminfo 2>/dev/null)
temp_c="null"
if [ -r /sys/class/thermal/thermal_zone0/temp ]; then
  traw=$(cat /sys/class/thermal/thermal_zone0/temp 2>/dev/null)
  [ -n "$traw" ] && temp_c=$(( traw / 1000 ))
fi

body="{\"ok\":true,\"cpu_pct\":$cpu_pct,\"load\":\"$l1 $l5 $l15\",\"ram_pct\":$ram_pct,\"ram_used_mb\":$ram_used_mb,\"ram_free_mb\":$ram_free_mb,\"ram_tot_mb\":$ram_tot_mb,\"uptime_sec\":$up_sec,\"dns\":\"$dns\",\"ttnet\":\"$tt_info\",\"storage\":\"$st_info\",\"pvr\":\"$pvr_info\",\"pvr_mounted\":$pvr_ok,\"chip\":\"BCM${chip_id:-7231}${chip_rev:-B2}\",\"cpu_mhz\":${cpu_mhz:-594},\"av_mem_mb\":${av_mb:-185},\"temp_c\":${temp_c}}"
send_json "$body"

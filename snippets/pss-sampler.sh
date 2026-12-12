#!/usr/bin/env bash
# Samples every 0.2 s the PHP processes whose command line contains $1 (the Psalm launcher path): sum of Pss
# (proportional set size: shared copy-on-write pages split between the processes), sum of VmRSS, process count.
# Writes "t sum_pss_mb sum_rss_mb n max_rss_mb" lines to $2 until the file $3 exists.
pattern="$1"
out="$2"
stop="$3"
: > "$out"
while [ ! -e "$stop" ]; do
  pss=0; rss=0; n=0; maxrss=0
  for d in /proc/[0-9]*; do
    cmd=$(tr '\0' ' ' < "$d/cmdline" 2>/dev/null) || continue
    case "$cmd" in
      *php*"$pattern"*) ;;
      *) continue ;;
    esac
    p=$(awk '/^Pss:/ {print $2; exit}' "$d/smaps_rollup" 2>/dev/null)
    r=$(awk '/^VmRSS:/ {print $2; exit}' "$d/status" 2>/dev/null)
    [ -n "$p" ] || continue
    pss=$((pss + p)); rss=$((rss + ${r:-0})); n=$((n + 1))
    if [ "${r:-0}" -gt "$maxrss" ]; then maxrss=${r:-0}; fi
  done
  if [ "$n" -gt 0 ]; then
    echo "$(date +%s.%N) $((pss / 1024)) $((rss / 1024)) $n $((maxrss / 1024))" >> "$out"
  fi
  sleep 0.2
done

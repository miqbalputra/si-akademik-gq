#!/bin/sh
# Run from the repository root. Only the fake php below may be executed.
set -eu
sh -n docker-entrypoint.sh
tmp=$(mktemp -d)
parent=''
cleanup() {
    if [ -n "$parent" ]; then
        kill -TERM "$parent" 2>/dev/null || :
        wait "$parent" || :
    fi
    rm -f "$tmp/php" "$tmp/log" "$tmp/first"
    rmdir "$tmp"
}
trap cleanup EXIT
export LOG="$tmp/log" FIRST="$tmp/first"
cat > "$tmp/php" <<'SH'
#!/bin/sh
echo "$*" >> "$LOG"
case "$2" in
    queue:work)
        if [ ! -f "$FIRST" ]; then touch "$FIRST"; exit 0; fi ;;
    schedule:work|octane:start) ;;
    migrate) exit 99 ;;
    *) exit 0 ;;
esac
trap 'echo "stopped $2" >> "$LOG"; exit 0' TERM
while :; do sleep 0.1; done
SH
chmod +x "$tmp/php"
export PATH="$tmp:$PATH"
test "$(command -v php)" = "$tmp/php"
unset RUN_MIGRATIONS SKIP_MIGRATIONS
for driver in database sync; do
    : > "$LOG"
    QUEUE_CONNECTION="$driver" sh docker-entrypoint.sh &
    parent=$!
    i=0
    until grep -q '^artisan octane:start ' "$LOG" && grep -q '^artisan schedule:work' "$LOG" &&
        { [ "$driver" = sync ] || [ "$(grep -c '^artisan queue:work ' "$LOG")" -ge 2 ]; }; do
        i=$((i+1))
        if [ "$i" -gt 100 ]; then cat "$LOG"; exit 1; fi
        sleep 0.1
    done
    sleep 0.2
    kill -TERM "$parent"
    wait "$parent"
    parent=''
    test "$(grep -c '^artisan migrate' "$LOG")" = 0
    grep -q '^stopped schedule:work' "$LOG"
    grep -q '^stopped octane:start' "$LOG"
    if [ "$driver" = database ]; then
        test "$(grep -c '^artisan queue:work ' "$LOG")" = 2
        grep -q 'queue:work .*--max-jobs=50 --max-time=3600' "$LOG"
        grep -q '^stopped queue:work' "$LOG"
    else
        test "$(grep -c '^artisan queue:work ' "$LOG")" = 0
    fi
    echo "$driver lifecycle OK"
done

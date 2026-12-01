#!/bin/sh
# Starts everything the CRM runs, once the image's own start up scripts have run (they come first,
# from its entrypoint). If the web server, PHP, the scheduler or house.php stops, the rest are
# stopped and the machine exits, so Fly starts it again whole rather than leaving a CRM that answers
# with nothing behind it.
cd /var/www/html

# The image writes its nginx config only when s6 starts it, so that one step is run here.
S6_INITIALIZED=true sh /etc/entrypoint.d/10-init-webserver-config.sh || exit 1

worker() {
  # Every queue Relaticle uses, the way its Horizon config lists them: with only the default one, an
  # import waited for ever at "Processing column values" (Mike, 1 Dec 2026).
  # `--max-time` ends the worker hourly on purpose, to keep its memory fresh; it is started again.
  php artisan queue:work --queue=default,imports,chat,emails-priority,emails-sync,emails-import,emails-bulk --sleep=3 --tries=3 --max-time=3600 --memory=192 &
  QUEUE=$!
}

/usr/local/sbin/php-fpm --nodaemonize & FPM=$!
nginx & WEB=$!
php artisan schedule:work & SCHEDULE=$!
(cd /opt/leo && exec php -d variables_order=EGPCS -S [::]:9090 /opt/leo/house.php) & HOUSE=$!
worker

stop() {
  kill $FPM $WEB $SCHEDULE $HOUSE $QUEUE 2>/dev/null
  wait
  exit "${1:-0}"
}
trap 'stop 0' TERM INT QUIT

while sleep 5; do
  kill -0 $QUEUE 2>/dev/null || worker
  for pid in $FPM $WEB $SCHEDULE $HOUSE; do
    if ! kill -0 $pid 2>/dev/null; then
      echo "leo-crm: process $pid stopped; stopping the machine so it starts again whole" >&2
      stop 1
    fi
  done
done

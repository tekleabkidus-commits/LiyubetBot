# Campaign and automation health

Both campaign engines need the Laravel scheduler every minute, a shared cache, and workers consuming the configured queue connection. On Laravel Cloud enable the App cluster Scheduler toggle. For an ordinary server, schedule `php artisan schedule:run` every minute using cron.

For this repository's Redis/Valkey queue deployment, keep `QUEUE_CONNECTION=redis`, the existing shared `CACHE_STORE=redis`, and a shared Redis/Valkey connection configured on every instance. Use supervised background workers, not a one-off shell:

```bash
php artisan queue:work redis --queue=telegram-interactive --sleep=1 --tries=3 --timeout=120
php artisan queue:work redis --queue=telegram-broadcast --sleep=1 --tries=3 --timeout=600
php artisan queue:work redis --queue=automation,default --sleep=1 --tries=5 --timeout=120
```

The Redis retry-after must exceed the longest job timeout (existing default 660 seconds). Restart workers on deploy. If using another queue backend, worker connections must match the actual `queue.default`; do not run Redis workers against a different backend.

Run the following in the production command console after deployment and again after a few scheduled ticks:

```bash
php artisan campaigns:diagnose
php artisan kemerbot:diagnose
php artisan schedule:list
```

The first command sends no messages and reports the last invocation of both campaign commands, due broadcasts, automation enrollment counts, delivery states and queue sizes. The second dispatches no-op worker probes. A short probe timeout is not definitive when a queue already has a backlog. A manual campaign command also updates its heartbeat; `schedule:list` alone shows definitions, not execution.

A recurring campaign is a scheduled template. Do not start the template itself: every occurrence has its own child and history. Campaigns at or above the configured Owner approval threshold must be approved on the parent; missing approval now leaves the due date intact and shows a reason in Campaigns. Review any old unapproved child campaigns before approving or cancelling them individually; this update does not approve, resend, delete or rewrite historical campaigns. If a template was manually completed previously, create a new recurring schedule.

Welcome journeys enroll only newly joined users while active, with a minimum one-hour first delay; inactive journeys enroll qualifying users. Existing users are not automatically enrolled into a newly created welcome journey. The conversion/activity exit conditions, topic preferences, opt-outs, quiet hours and daily contact limits can legitimately defer or stop deliveries. Check these settings and the enrollment count before diagnosing an empty automation queue.

Workers must see the same image storage as the web application. Use shared object storage (or a genuinely shared mount) for campaign and automation images. A missing automation image is now recorded as a failed delivery rather than remaining indefinitely in sending. Re-upload inaccessible images for future deliveries. Do not blindly retry old marketing jobs or remove contact safeguards.

If running commands manually to diagnose production, note that `broadcasts:process-due` and `automations:run` can dispatch real messages. Use the read-only diagnostic first.

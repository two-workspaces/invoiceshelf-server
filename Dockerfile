# The official InvoiceShelf image (nginx, PHP-FPM and Laravel's scheduler), pinned to
# a release. The wrapper adds what Railway needs: InvoiceShelf's setup is finished before the
# site opens, so no visitor can become its administrator; the setup's own addresses are closed;
# database upgrades run on start; installed modules live on the volume; nginx passes on
# the visitor's address from Railway's edge; PHP is sized from the plan's memory; and a page
# says what to fix instead of a crash loop.
FROM invoiceshelf/invoiceshelf:2.4.9

USER root

# The volume is mounted over storage/, so what the image ships there is kept aside and put
# back on start. Modules/ is where InvoiceShelf unpacks the modules a user installs.
RUN set -eux; \
	mkdir -p /usr/local/share/railway; \
	cp -a /var/www/html/storage /usr/local/share/railway/storage; \
	test ! -e /var/www/html/Modules; \
	ln -s storage/Modules /var/www/html/Modules; \
	chown -h www-data:www-data /var/www/html/Modules

# InvoiceShelf 2.4.9 prints the web server's reply headers into every invoice, estimate and
# receipt PDF it shows, in front of the "%PDF-" that a PDF must start with, and strict readers
# refuse such a file. Upstream fixed it in the 3.0 line (InvoiceShelf pull request 727).
RUN set -eux; \
	f=/var/www/html/app/Traits/GeneratesPdfTrait.php; \
	test "$(grep -c 'make($pdf->stream(), 200' $f)" = 1; \
	sed -i 's/make($pdf->stream(), 200/make($pdf->output(), 200/' $f; \
	php -l $f

COPY railway/setup.php railway/notice.php railway/installed.html /usr/local/share/railway/
COPY railway/nginx.conf /etc/nginx/trusted-proxy/railway.conf
COPY railway/fastcgi_params /tmp/fastcgi_params
COPY railway/php.ini /usr/local/etc/php/conf.d/zz-railway.ini
COPY --chmod=0755 railway/railway-notice railway/railway-entrypoint /usr/local/bin/

# setup.php follows the seeder that upstream's setup page runs. The build stops when a new
# version changes that seeder or the image's start scripts: compare them before bumping.
RUN set -eux; \
	cat /tmp/fastcgi_params >>/etc/nginx/fastcgi_params; rm /tmp/fastcgi_params; \
	grep -q '^worker_processes  auto;' /etc/nginx/nginx.conf.template; \
	sed -i 's/^worker_processes  auto;/worker_processes 2;/' /etc/nginx/nginx.conf.template; \
	bash -n /usr/local/bin/railway-entrypoint; \
	for f in /usr/local/share/railway/*.php; do php -l "$f"; done; \
	printf '%s\n' \
		'd2eb33c0ab57a1e41dee465d4cf5ac547aa5217e1ca58b2daeff98323ef849e5  /var/www/html/database/seeders/UsersTableSeeder.php' \
		'ab80701841a430a4c5bd5a2f698df243fdd81a634bc13bee16efbb53892cab9d  /etc/entrypoint.d/00-setup.sh' \
		'48d4929baaef024bbaddce81340f8a2e47612125314a9f434edf61360a151e72  /inject.sh' \
		'6ec2a5ee70b1669aed76bca50c30bf7d16936e7c79c46c26fffec96b08ce52d1  /etc/nginx/site-opts.d/http.conf.template' \
		| sha256sum -c -; \
	grep -q "prefix('installation')" /var/www/html/routes/api.php

ENV TRUSTED_PROXY=railway \
	PHP_FPM_PM_MAX_REQUESTS=500 \
	SHOW_WELCOME_MESSAGE=false \
	AUTORUN_LARAVEL_MIGRATION=false \
	AUTORUN_LARAVEL_OPTIMIZE=false \
	AUTORUN_LARAVEL_CONFIG_CACHE=false \
	AUTORUN_LARAVEL_ROUTE_CACHE=false \
	AUTORUN_LARAVEL_VIEW_CACHE=false \
	AUTORUN_LARAVEL_EVENT_CACHE=false

ENTRYPOINT ["railway-entrypoint"]
CMD []

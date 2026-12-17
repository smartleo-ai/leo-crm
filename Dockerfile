# The CRM beside a Leo: Relaticle (AGPL-3.0 with its Integration Exception,
# github.com/relaticle/relaticle), run from its own published image with its name and logo replaced
# by Leo CRM's (`brand/`). README.md here has the steps.
#
# One install for the whole house, one workspace for each business (Mike's go, 30 Nov 2026).
# Relaticle's own cloud sells workspaces from one install, and its CRM records carry a workspace
# scope that returns nothing when no workspace is bound, so a business's key reads its own
# workspace and no other. A copy per business, as signing does, would cost a web server, a worker
# and a scheduler each.
#
# Two changes to Relaticle, both for its trademark policy, which asks a house hosting it for others
# to use its own name and logo: the logo components, icons and email logo are Leo's, and its text
# says Leo CRM where it said Relaticle (`brand/rebrand.sh`). Changed, it is a modified version under
# the AGPL, so this folder is published at github.com/smartleo-ai/leo-crm and the sign in page says
# so. Beside it, never inside it: the queue worker and the scheduler the image leaves to separate
# containers, and `house.php`, which the Leo house calls to make a business its workspace and key.
#
# To take a new release, change the tag and deploy again; the image brings its database up to date
# on start.
FROM ghcr.io/relaticle/relaticle:3.14.1

USER root

# Every process on one machine, started by `run.sh`. The image's own supervisor (s6) has to be the
# first process on a machine, which on Fly it is not, so the image's start up scripts run as usual
# (its entrypoint: migrations, caches, the nginx config) and then `run.sh` starts the web server,
# PHP, the queue worker, the scheduler and `house.php`, and stops the machine if any of them stops,
# so Fly starts it again whole. The database is the queue: Redis is only needed by Relaticle's chat
# assistant, which Leo does not use.
COPY --chown=www-data:www-data house.php provision.php /opt/leo/
COPY --chmod=755 run.sh /opt/leo/run.sh

# Leo CRM's name and logo in place of Relaticle's.
COPY --chown=www-data:www-data brand/views/logo-lockup.blade.php brand/views/wordmark.blade.php /var/www/html/resources/views/components/brand/
COPY --chown=www-data:www-data brand/public/ /var/www/html/public/
COPY --chmod=755 brand/rebrand.sh /opt/leo/rebrand.sh
COPY --chmod=755 brand/norela.sh /opt/leo/norela.sh
COPY --chmod=755 brand/mail.sh /opt/leo/mail.sh
COPY --chown=www-data:www-data brand/deals/PeopleOpportunitiesRelationManager.php /var/www/html/app/Filament/Resources/PeopleResource/RelationManagers/OpportunitiesRelationManager.php
COPY --chown=www-data:www-data brand/deals/CompanyOpportunitiesRelationManager.php /var/www/html/app/Filament/Resources/CompanyResource/RelationManagers/OpportunitiesRelationManager.php
COPY --chmod=755 brand/deals.sh /opt/leo/deals.sh
COPY --chmod=755 company-views.sh /opt/leo/company-views.sh
COPY --chown=www-data:www-data lock/LeoHouseFieldsServiceProvider.php /var/www/html/app/Providers/LeoHouseFieldsServiceProvider.php
COPY --chmod=755 lock/lock.sh /opt/leo/lock.sh
COPY --chmod=755 people-overview.sh /opt/leo/people-overview.sh
COPY --chown=www-data:www-data sales/SalesColumns.php /var/www/html/app/Filament/Leo/SalesColumns.php
COPY --chmod=755 sales.sh /opt/leo/sales.sh
COPY --chown=www-data:www-data mass/MassSendNotice.php /var/www/html/app/Filament/Leo/MassSendNotice.php
COPY mass/patch.php /opt/leo/mass-patch.php
COPY --chmod=755 mass-send.sh /opt/leo/mass-send.sh
# Open CRM in Leo signs the person in, with no password (Mike, 17 Dec 2026): `signin/`.
COPY --chown=www-data:www-data signin/LeoSignInServiceProvider.php /var/www/html/app/Providers/LeoSignInServiceProvider.php
COPY --chown=www-data:www-data signin/SignInController.php /var/www/html/app/Http/Controllers/Leo/SignInController.php
COPY --chmod=755 signin/signin.sh /opt/leo/signin.sh
# Many people in one call, for a store's customers (ticket 244): `bulk/`.
COPY --chown=www-data:www-data bulk/LeoBulkServiceProvider.php /var/www/html/app/Providers/LeoBulkServiceProvider.php
COPY --chown=www-data:www-data bulk/PeopleBulkController.php /var/www/html/app/Http/Controllers/Leo/PeopleBulkController.php
COPY --chmod=755 bulk/bulk.sh /opt/leo/bulk.sh
# What was sent to many people at once, for Leo to read (Mike, 17 Dec 2026): `sent/`.
COPY --chown=www-data:www-data sent/LeoSentServiceProvider.php /var/www/html/app/Providers/LeoSentServiceProvider.php
COPY --chown=www-data:www-data sent/SentEmailsController.php /var/www/html/app/Http/Controllers/Leo/SentEmailsController.php
COPY --chmod=755 sent/sent.sh /opt/leo/sent.sh
RUN /opt/leo/rebrand.sh && /opt/leo/norela.sh && /opt/leo/mail.sh && /opt/leo/deals.sh && /opt/leo/company-views.sh && /opt/leo/lock.sh && /opt/leo/people-overview.sh && /opt/leo/sales.sh && /opt/leo/mass-send.sh && /opt/leo/signin.sh && /opt/leo/bulk.sh && /opt/leo/sent.sh && chown -R www-data:www-data /var/www/html/lang /var/www/html/resources /var/www/html/packages /var/www/html/app /var/www/html/config

USER www-data
CMD ["/opt/leo/run.sh"]

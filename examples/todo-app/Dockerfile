# Local demo only: it uses PHP's development server and signs users in without a password.

FROM node:22-alpine AS client
RUN apk add --no-cache git
# PowerSync's own demo client, unmodified.
RUN git clone -q https://github.com/powersync-ja/self-host-demo /src \
    && git -C /src checkout -q 40b304840996bd47abe6b7e3456eea283894f803
WORKDIR /src/demos/nodejs/demo-app
RUN npm install -g pnpm@11 && pnpm install --frozen-lockfile
ENV VITE_BACKEND_URL=http://localhost:8000 VITE_POWERSYNC_URL=http://localhost:8080 VITE_CHECKPOINT_MODE=managed
RUN pnpm run build

FROM php:8.4-cli-alpine
RUN apk add --no-cache libpq-dev && docker-php-ext-install pdo_pgsql
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
RUN composer create-project laravel/laravel:^13.0 . --no-scripts --no-dev --no-interaction && cp .env.example .env

# This package, from the repository. In your own app: composer require ergialiko/laravel-powersync
COPY composer.json /package/
COPY config /package/config
COPY database /package/database
COPY routes /package/routes
COPY src /package/src
RUN composer config repositories.powersync '{"type": "path", "url": "/package", "options": {"symlink": false}}' \
    && composer require ergialiko/laravel-powersync:@dev --update-no-dev --no-interaction

COPY examples/todo-app/laravel ./
RUN php artisan powersync:install
COPY --from=client /src/demos/nodejs/demo-app/dist ./public
COPY examples/todo-app/start.sh /start.sh

EXPOSE 8000
CMD ["sh", "/start.sh"]

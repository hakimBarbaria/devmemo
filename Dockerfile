FROM php:8.3-cli-alpine

RUN addgroup -S app && adduser -S app -G app \
    && mkdir -p /app /data \
    && chown app:app /data

WORKDIR /app

COPY public ./public
COPY src ./src
COPY views ./views

ENV DB_PATH=/data/app.sqlite

USER app
EXPOSE 8000

CMD ["php", "-S", "0.0.0.0:8000", "-t", "public", "public/index.php"]
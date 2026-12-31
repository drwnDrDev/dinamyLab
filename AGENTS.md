# Project guidance

## Tests

- Run Laravel tests inside the Docker `app` service, never with host PHP.
- Use `docker compose exec -T -e APP_CONFIG_CACHE=/tmp/dinamylab-test-config.php app php artisan test` so a development config cache cannot override PHPUnit's isolated SQLite in-memory settings.

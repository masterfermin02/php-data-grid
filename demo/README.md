# Demo

Three grids with invented data in SQLite, with the Spanish texts: products (create, edit, delete, export), orders limited to one store where only drafts can change, and a read-only array.

It uses the package from the parent folder, so changes there show up on reload.

```bash
composer install
composer serve   # http://localhost:8081
composer reset   # back to the initial data
```

The browser tests in [`e2e/`](../e2e) run on private copies of this demo, never on its own database.

## Things to try

- Search `%` in Productos: only "100% algodón_orgánico" should appear.
- Search `script`: it should show as text, without opening an alert.
- Export to CSV: `=1+1` should start with an apostrophe.
- Add a product without a name.
- In Pedidos, only drafts have Editar and Eliminar, and orders from store 2 never appear.
- Sort or change page in one grid: the others should not change.

## Public version

With `DEMO_PUBLIC=1` anyone can use the demo safely. Everybody reads the same sample data, and the first change gives the visitor a private copy that:

- only that visitor sees,
- is deleted one hour after the last change, or with the "Volver a los datos iniciales" button,
- holds 1 MB at most. The server keeps 300 copies, and drops the oldest ones first.

[`Dockerfile`](Dockerfile) builds it for any container host, and [`fly.toml`](fly.toml) has the settings for Fly.io. From the repository root:

```bash
docker build -f demo/Dockerfile -t php-data-grid-demo .
docker run --rm -p 8080:8080 php-data-grid-demo   # http://localhost:8080
fly deploy . --config demo/fly.toml --ha=false
```

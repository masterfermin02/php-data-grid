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

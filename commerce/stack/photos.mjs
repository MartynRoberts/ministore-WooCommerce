import { rows } from "../catalogue.mjs";
import { download } from "../media.mjs";

// WooCommerce generates its own thumbnails from the gallery originals.
await download([...new Set(rows.flatMap(row => row.images))]);

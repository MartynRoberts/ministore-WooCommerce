import { cache } from "react";
import { searchCatalogue } from "@/features/products/api/catalogue";
import { parseCatalogueQuery } from "@/features/products/utils/catalogue-query";
import { getShopSession } from "@/features/shop/actions/shop";
import ProductListClient from "@/features/products/components/ProductListClient";
import { getStore } from "@/lib/seo/store";
import { metadata, type Page } from "@/lib/seo/model";
import SearchGraph from "../_components/SearchGraph";

type Props = { searchParams: Promise<Record<string, string | string[] | undefined>> };

const listing = cache(async (raw: string) => {
  const params = new URLSearchParams(raw);
  const query = parseCatalogueQuery(params);
  const favourites = query.favouritesOnly ? (await getShopSession()).favourites : [];
  const [store, result] = await Promise.all([getStore(), searchCatalogue(query, favourites)]);
  const site = store.global.site || "Mini Store";
  const category = store.categories[query.category];
  const name = category?.name || query.category.replaceAll("-", " ");
  const canonical = new URLSearchParams();
  if (query.category) canonical.set("category", query.category);
  if (query.search) canonical.set("q", query.search);
  if (query.favouritesOnly) canonical.set("favs", "true");
  if (query.pageSize !== 24) canonical.set("pageSize", String(query.pageSize));
  if (result.page > 1) canonical.set("page", String(result.page));
  if (query.sort !== "relevance" && result.totalPages > 1) canonical.set("sort", query.sort);
  const filtered = !!query.search || query.favouritesOnly || query.sort !== "relevance" || query.pageSize !== 24;
  const page: Page = {
    kind: query.category ? "category" : "shop",
    path: "/products" + (canonical.size ? "?" + canonical : ""),
    name: query.category ? name : query.search ? "Search results for “" + query.search.slice(0, 60) + "”" : "Shop all products",
    fields: query.category ? category ?? { hidden: true } : store.shop,
    photo: category?.photo,
    exclude: filtered || !result.total || query.page !== result.page,
    suffix: result.page > 1 ? " – Page " + result.page : "",
    description: query.category
      ? category?.intro.slice(0, 160) || "Browse " + name + " products at " + site + ". Compare product details, ratings, prices and availability."
      : "Browse the complete " + site + " catalogue. Filter products by category and compare details, ratings, prices and availability.",
  };
  return { store, page, query, result };
});

async function read({ searchParams }: Props) {
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(await searchParams)) {
    if (value !== undefined) params.set(key, Array.isArray(value) ? value[0] : value);
  }
  return listing(params.toString());
}

export async function generateMetadata(props: Props) {
  const data = await read(props).catch(() => null);
  return data ? metadata(data.store, data.page) : { title: "Products unavailable", robots: { index: false, follow: false } };
}

export default async function ProductListPage(props: Props) {
  const { store, page, query, result } = await read(props);
  return <>
    {!page.exclude && <SearchGraph store={store} page={page} />}
    <ProductListClient result={result} query={query} />
  </>;
}

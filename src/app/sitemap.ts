import { api } from "@/lib/api";
import { getStore } from "@/lib/seo/store";
import { sitemapEntries } from "@/lib/seo/model";

export const dynamic = "force-dynamic";

export default async function sitemap() {
  const store = await getStore();
  return sitemapEntries(store, store.enabled ? await api.getProducts() : []);
}

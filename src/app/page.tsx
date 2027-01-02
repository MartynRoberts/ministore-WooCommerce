import { getContent } from "@/lib/content";
import { api } from "@/lib/api";
import { getStore } from "@/lib/seo/store";
import { home, metadata } from "@/lib/seo/model";
import StoreHome from "./_components/StoreHome";
import SearchGraph from "./_components/SearchGraph";

export async function generateMetadata() {
  const store = await getStore();
  return metadata(store, home(store));
}

export default async function HomePage() {
  const [products, content, store] = await Promise.all([api.getProducts(), getContent(), getStore()]);
  return <>
    <SearchGraph store={store} page={home(store)} />
    <StoreHome content={content} products={products} />
  </>;
}

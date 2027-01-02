import ViewEvent from "@/app/_components/ViewEvent";
import { notFound } from "next/navigation";
import { api } from "@/lib/api";
import ProductDetailView from "@/features/products/components/ProductDetailView";
import { rankRecommendations } from "@/features/products/utils/recommendations";
import { getStore } from "@/lib/seo/store";
import { detail, metadata } from "@/lib/seo/model";
import SearchGraph from "../../_components/SearchGraph";

type Props = { params: Promise<{ slug: string }>; searchParams: Promise<{ size?: string }> };

export async function generateMetadata({ params }: Props) {
  const product = await api.getProduct(Number((await params).slug)).catch(() => undefined);
  if (product === null) return { title: "Product not found" };
  if (!product) return { title: "Product unavailable", robots: { index: false, follow: false } };
  return metadata(await getStore(), detail(product));
}

export default async function ProductDetailPage({ params, searchParams }: Props) {
  const record = await api.getProduct(Number((await params).slug));
  if (!record) notFound();
  const [store, products, reviews] = await Promise.all([
    getStore(), api.getProducts(), record.reviewCount ? api.reviews(record.wooId) : [],
  ]);
  const product = { ...record, reviews };
  const size = (await searchParams).size;
  return <>
    <ViewEvent name="product_view" productId={product.id} />
    <SearchGraph store={store} page={detail(product)} />
    <ProductDetailView product={product} initialSize={size} recommendations={rankRecommendations(product, products)} />
  </>;
}

import ViewEvent from "@/app/_components/ViewEvent";
import BasketClient from "@/features/basket/components/BasketClient";
import { api } from "@/lib/api";
import BasketRecommendations from "./BasketRecommendations";

export default async function BasketPage() {
  const products = await api.getProducts();
  return <>
    <ViewEvent name="basket_view" />
    <BasketClient recommendations={<BasketRecommendations products={products.slice(0, 4)} />} />
  </>;
}

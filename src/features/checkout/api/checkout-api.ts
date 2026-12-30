import "server-only";
import { freshProducts } from "@/lib/api";
import type { CheckoutProduct } from "../utils/checkout";

export async function getCheckoutProducts(): Promise<CheckoutProduct[]> {
  return freshProducts();
}

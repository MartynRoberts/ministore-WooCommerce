"use server";

import { cookies } from "next/headers";
import { randomBytes } from "node:crypto";
import { revalidatePath } from "next/cache";
import { api } from "@/lib/api";
import { getShopStore } from "@/lib/database/shop-store";
import { rankRecommendations } from "@/features/products/utils/recommendations";
import { getVariants, isDeliveryMethod, validateProductId, validateQuantity, type BasketProduct, type ShopSession, type StoredShop, type DeliveryMethod } from "@/features/basket/utils/basket";
import { wooSession, emptySession } from "../cart";

const COOKIE_NAME = "ministore_session_v2";
const validSessionId = (id?: string): id is string => Boolean(id && /^[a-f0-9]{64}$/.test(id));
async function sessionId(create = false) {
  const jar = await cookies();
  const id = jar.get(COOKIE_NAME)?.value;
  if (validSessionId(id)) return id;
  if (!create) return null;
  const next = randomBytes(32).toString("hex");
  const secure = process.env.NODE_ENV === "production" || process.env.NEXT_PUBLIC_SITE_URL?.startsWith("https://");
  jar.set(COOKIE_NAME, next, { httpOnly: true, sameSite: "lax", secure, path: "/", maxAge: 60 * 60 * 24 * 30 });
  return next;
}
export async function getShopSession(): Promise<ShopSession> {
  const id = await sessionId();
  return id ? wooSession(id) : emptySession();
}
async function mutate(change: (shop: StoredShop) => void) {
  const id = (await sessionId(true))!;
  await getShopStore().update(id, change);
  revalidatePath("/", "layout");
  return wooSession(id);
}
export async function addToBasket(productId: number, variantId: string) {
  validateProductId(productId);
  const product = await api.getProduct(productId);
  if (!product) throw new Error("This product is unavailable.");
  const option = getVariants(product).find(item => item.id === variantId);
  if (!option?.wooId) throw new Error("Choose a valid product option.");
  const session = await wooSession((await sessionId(true))!, { kind: "add", id: option.wooId, variantId });
  const products = await api.getProducts();
  const basketProductIds = new Set(session.basket.lines.map(line => line.productId));
  const candidates = products.filter(candidate =>
    candidate.category === product.category && (candidate.stock ?? 1) > 0 && !basketProductIds.has(candidate.id)
  );
  return {
    ...session,
    recommendations: rankRecommendations(product, candidates, 2).map<BasketProduct>(
      ({ id, title, category, image, price, stock, sizes, wooId }) => ({ id, title, category, image, price, stock, sizes, wooId }),
    ),
  };
}
export async function setBasketQty(variantId: string, quantity: number) {
  validateQuantity(quantity);
  const id = await sessionId();
  if (!id) throw new Error("Your basket is empty.");
  return wooSession(id, { kind: "quantity", variantId, quantity });
}
export async function setDelivery(method: DeliveryMethod) {
  if (!isDeliveryMethod(method)) throw new Error("Invalid delivery option.");
  return wooSession((await sessionId(true))!, { kind: "delivery", method });
}
export async function setCoupon(code: string | null) {
  if (code !== null && (typeof code !== "string" || code.length > 32)) throw new Error("Invalid coupon.");
  return wooSession((await sessionId(true))!, { kind: "coupon", code: code?.trim() ?? null });
}
export async function toggleFavourite(productId: number, selected?: boolean) {
  validateProductId(productId);
  if (selected !== undefined && typeof selected !== "boolean") throw new Error("Invalid favourite selection.");
  return mutate(shop => {
    const exists = shop.favs.includes(productId);
    const shouldSave = selected ?? !exists;
    if (!shouldSave) shop.favs = shop.favs.filter(id => id !== productId);
    else if (!exists) {
      if (shop.favs.length >= 500) throw new Error("You have reached the favourites limit.");
      shop.favs.push(productId);
    }
  });
}
export async function clearBasket() {
  return wooSession((await sessionId(true))!, { kind: "clear" });
}
export async function clearFavourites() {
  return mutate(shop => { shop.favs = []; });
}

export async function getCurrentSessionId() {
  return sessionId();
}

import "server-only";
import { createHash, randomUUID } from "node:crypto";
import { basketReviewKey } from "@/features/basket/utils/basket";
import { checkoutCart } from "@/features/shop/cart";
import { ownerHeaders, wooOrders } from "@/features/orders/woo-orders";
import { getShopStore } from "@/lib/database/shop-store";
import { CheckoutValidationError, parseCustomer } from "./utils/checkout";

export async function purchase(session: string, form: FormData) {
  const customer = parseCustomer(form);
  const [first_name, ...rest] = customer.name.split(/\s+/);
  if (!rest.length) throw new CheckoutValidationError({ name: "Enter your first and last name." });
  const address = {
    first_name, last_name: rest.join(" "), address_1: customer.address,
    postcode: customer.postcode, city: customer.city, country: "GB",
  };

  // Concurrent tabs share one attempt until the next empty cart is filled.
  const { attempt, cartToken } = await getShopStore().update(session, shop => {
    shop.attempt ??= randomUUID();
  });
  const reconcile = async () => (await wooOrders(session)).find(order => order.attempt === attempt);
  const existing = await reconcile();
  if (existing) return { id: existing.id };
  const changed = { error: "Your basket or available delivery options changed. Return to your basket and check stock and prices." };
  if (!cartToken || !attempt) return changed;
  const { basket, lines, token, cod } = await checkoutCart(cartToken);
  if (!basket.canCheckout || !basket.total || form.get("review") !== basketReviewKey(basket)) return changed;

  if (!cod) return { error: "Cash on delivery is unavailable. Choose another delivery method." };

  const review = [lines, basket.deliveryMethod, basket.delivery, basket.discount ? [basket.discount.code] : [], basket.total];
  let rejected = false;
  try {
    const response = await fetch("http://127.0.0.1:8898/wp-json/wc/store/v1/checkout", {
      method: "POST", cache: "no-store", redirect: "error", signal: AbortSignal.timeout(30000),
      headers: {
        ...ownerHeaders(session), "Cart-Token": token, "X-Mini-Attempt": attempt,
        "X-Mini-Review": createHash("sha256").update(JSON.stringify(review)).digest("hex"),
      },
      body: JSON.stringify({
        shipping_address: address, billing_address: { ...address, email: customer.email },
        payment_method: "cod", expected_total: String(basket.total),
      }),
    });
    rejected = response.status === 400 || response.status === 409;
    await response.body?.cancel();
  } catch {
    // A timeout can follow a successful commit. Never replay the POST here.
  }
  const placed = await reconcile();
  if (placed) return { id: placed.id };
  if (rejected) return { error: "Checkout could not proceed. Check your UK delivery details, basket availability and order history before retrying." };
  throw new Error("Unknown checkout result");
}

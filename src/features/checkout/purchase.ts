import { wooInternal } from "@/lib/woo-url";
import "server-only";
import { readFileSync } from "node:fs";
import { createHash, randomUUID } from "node:crypto";
import { basketReviewKey } from "@/features/basket/utils/basket";
import { checkoutCart } from "@/features/shop/cart";
import { ownerHeaders, wooOrders } from "@/features/orders/woo-orders";
import { getShopStore } from "@/lib/database/shop-store";
import { CheckoutValidationError, parseCustomer } from "./utils/checkout";

export function cardSandbox() {
  let session = process.env.MINISTORE_STRIPE_SESSION;
  let key = process.env.MINISTORE_STRIPE_PUBLIC;
  let expires = Number(process.env.MINISTORE_STRIPE_EXPIRES);
  if (process.env.MINISTORE_SANDBOX_FILE) {
    try {
      ({ session, key, expires } = JSON.parse(readFileSync(process.env.MINISTORE_SANDBOX_FILE, "utf8")));
    } catch { return; }
  }
  if (session && /^[a-f0-9]{64}$/.test(session) && key && /^pk_test_[a-zA-Z0-9]+$/.test(key)
      && expires > Date.now()) return { session, key };
}

export async function purchase(session: string, form: FormData) {
  const payment = form.get("method") ?? "cod";
  const card = form.get("card");
  const sandbox = payment === "stripe" ? cardSandbox() : undefined;
  if (payment !== "cod" && (!sandbox || typeof card !== "string" || !/^pm_[a-zA-Z0-9]+$/.test(card))) {
    return { error: "Test card payment is unavailable. Check the sandbox and card details." };
  }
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
  // The extension empties its own browser session after 3DS, not the Store API
  // cart. Retain the attempt for replay protection until the next basket starts.
  const releaseCart = () => getShopStore().update(session, shop => {
    if (shop.attempt === attempt && shop.cartToken === cartToken) delete shop.cartToken;
  });
  const existing = await reconcile();
  if (existing?.method === "stripe" && existing.status === "failed") {
    if (!sandbox) return { error: "Retry this order with another test card or start a new basket for cash on delivery." };
  } else if (existing) {
    if (existing.method === "stripe") await releaseCart();
    return { id: existing.id };
  }
  const changed = { error: "Your basket or available delivery options changed. Return to your basket and check stock and prices." };
  if (!cartToken || !attempt) return changed;
  const { basket, lines, token, cod, stripe } = await checkoutCart(cartToken, sandbox?.session);
  if (!basket.canCheckout || !basket.total || form.get("review") !== basketReviewKey(basket)) return changed;

  if (sandbox && !stripe) return { error: "Stripe test cards are currently unavailable." };
  if (!sandbox && !cod) return { error: "Cash on delivery is unavailable. Choose another delivery method." };

  const review = [lines, basket.deliveryMethod, basket.delivery, basket.discount ? [basket.discount.code] : [], basket.total];
  let confirmation: { id: string; clientSecret: string; nonce: string } | undefined;
  let rejected = false;
  try {
    const response = await fetch(wooInternal + "/wp-json/wc/store/v1/checkout", {
      method: "POST", cache: "no-store", redirect: "error", signal: AbortSignal.timeout(60000),
      headers: {
        ...ownerHeaders(session), ...(sandbox && { "X-Ministore-Sandbox": sandbox.session }), "Cart-Token": token, "X-Mini-Attempt": attempt,
        "X-Mini-Review": createHash("sha256").update(JSON.stringify(review)).digest("hex"),
      },
      body: JSON.stringify({
        shipping_address: address, billing_address: { ...address, email: customer.email },
        payment_method: payment, expected_total: String(basket.total),
        ...(sandbox && { payment_data: [
          { key: "payment_method", value: "stripe" },
          { key: "wc-stripe-payment-method", value: card },
          { key: "wc_stripe_selected_upe_payment_type", value: "card" },
        ] }),
      }),
    });
    rejected = response.status === 400 || response.status === 409;
    if (sandbox && response.ok) {
      const result = await response.json();
      const redirect = result.payment_result?.payment_details?.find((d: { key: string }) => d.key === "redirect")?.value;
      const match = typeof redirect === "string" && /^#wc-stripe-confirm-pi:([0-9]+):(pi_[a-zA-Z0-9]+_secret_[a-zA-Z0-9]+):([a-zA-Z0-9]+)$/.exec(redirect);
      if (match && match[1] === String(result.order_id)) {
        confirmation = { id: match[1], clientSecret: match[2], nonce: match[3] };
      }
    } else await response.body?.cancel();
  } catch {
    // A timeout can follow a successful commit. Never replay the POST here.
  }
  const placed = await reconcile();
  if (placed?.method === "stripe") {
    if (placed.status === "failed") return { error: "Card payment failed. Check your details or try another test card." };
    await releaseCart();
    if (placed.status === "pending" && confirmation?.id === placed.id) return { confirmation };
  }
  if (placed) return { id: placed.id };
  if (rejected) return { error: "Checkout could not proceed. Check your UK delivery details, basket availability and order history before retrying." };
  throw new Error("Unknown checkout result");
}

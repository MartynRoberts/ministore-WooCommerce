import { wooInternal } from "@/lib/woo-url";
import "server-only";
import { randomUUID } from "node:crypto";
import { z } from "zod";
import { api } from "@/lib/api";
import { getShopStore } from "@/lib/database/shop-store";
import { getVariants, isDeliveryMethod, MAX_QUANTITY, type BasketQuote, type DeliveryMethod, type ShopSession } from "@/features/basket/utils/basket";

const endpoint = wooInternal + "/wp-json/wc/store/v1/cart";
const pence = z.string().regex(/^\d+$/).transform(Number).pipe(z.int().nonnegative());
const currency = { currency_code: z.literal("GBP"), currency_minor_unit: z.literal(2) };
const schema = z.object({
  items: z.array(z.object({
    id: z.int().positive(), key: z.string().min(1), quantity: z.int().positive(),
    quantity_limits: z.object({ maximum: z.int().nonnegative() }),
    prices: z.object({ ...currency, price: pence }),
    totals: z.object({ ...currency, line_subtotal: pence }),
  })),
  coupons: z.array(z.object({ code: z.string().min(1) })).max(1),
  shipping_rates: z.array(z.object({
    package_id: z.int().nonnegative(),
    shipping_rates: z.array(z.object({
      ...currency, name: z.string(), rate_id: z.string().min(1), selected: z.boolean(), price: pence,
    })),
  })).max(1),
  payment_methods: z.array(z.string()).optional(),
  errors: z.array(z.unknown()),
  totals: z.object({
    ...currency, total_items: pence, total_shipping: pence.nullable(), total_discount: pence,
    total_price: pence, total_tax: z.literal("0"), total_fees: z.literal("0"),
  }),
});
type Cart = z.infer<typeof schema>;
type Body = Record<string, string | number>;
type Change =
  | { kind: "add"; id: number; variantId: string }
  | { kind: "quantity"; variantId: string; quantity: number }
  | { kind: "delivery"; method: DeliveryMethod }
  | { kind: "coupon"; code: string | null }
  | { kind: "clear" };

async function request(token?: string, route = "", body?: Body, sandbox?: string) {
  const response = await fetch(endpoint + route, {
    method: body ? "POST" : "GET", cache: "no-store", redirect: "error",
    signal: AbortSignal.timeout(20000),
    headers: { "Content-Type": "application/json", ...(sandbox && { "X-Ministore-Sandbox": sandbox }), ...(token && { "Cart-Token": token }) },
    body: body && JSON.stringify(body),
  });
  const next = response.headers.get("Cart-Token");
  if (!response.ok || !next) throw new Error("Basket request failed");
  return { token: next, cart: schema.parse(await response.json()) };
}

function methods(cart: Cart) {
  return (cart.shipping_rates[0]?.shipping_rates ?? []).map(rate => {
    const method = rate.name.toLowerCase();
    if (!isDeliveryMethod(method)) throw new Error("Unrecognised delivery method");
    return { ...rate, method };
  });
}

async function present(cart: Cart) {
  const products = cart.items.length ? await api.getProducts() : [];
  const keys = new Map<string, string>();
  const lines = cart.items.map(item => {
    const product = products.find(p => p.wooId === item.id || p.sizes?.some(size => size.id === item.id));
    const variant = product && getVariants(product).find(v => v.wooId === item.id);
    // Keep an unmapped line removable, even if its product was hidden after adding.
    const variantId = variant?.id ?? "unavailable-" + item.id;
    if (keys.has(variantId)) throw new Error("Duplicate cart line");
    keys.set(variantId, item.key);
    return {
      productId: product?.id ?? item.id, variantId, quantity: item.quantity,
      title: product?.title ?? "Unavailable product", image: product?.image ?? "",
      variantLabel: variant?.label ?? "Unavailable option",
      unitPrice: item.prices.price, total: item.totals.line_subtotal,
      available: Boolean(variant && item.quantity <= item.quantity_limits.maximum &&
        item.quantity <= (variant.stock ?? 0) && item.quantity <= MAX_QUANTITY),
    };
  });
  const rates = methods(cart);
  const selected = rates.find(rate => rate.selected);
  const { total_items: subtotal, total_shipping, total_discount: amount, total_price: total } = cart.totals;
  const delivery = total_shipping ?? 0;
  if (subtotal !== lines.reduce((sum, line) => sum + line.total, 0) ||
      subtotal + delivery - amount !== total || (selected && selected.price !== delivery)) {
    throw new Error("Inconsistent basket totals");
  }
  const basket: BasketQuote = {
    lines, subtotal, delivery, total, currency: "GBP",
    count: lines.reduce((sum, line) => sum + line.quantity, 0),
    deliveryMethod: selected?.method ?? "standard",
    rates: Object.fromEntries(rates.map(rate => [rate.method, rate.price])),
    discount: cart.coupons.length ? { code: cart.coupons[0].code, amount } : undefined,
    canCheckout: Boolean(lines.length && selected && !cart.errors.length && lines.every(line => line.available)),
  };
  return { basket, keys };
}

export async function checkoutCart(token: string, sandbox?: string) {
  const current = await request(token, "", undefined, sandbox);
  const { basket } = await present(current.cart);
  const lines = current.cart.items.map(item => [item.id, item.quantity, item.totals.line_subtotal]);
  return { basket, lines, token: current.token, stripe: current.cart.payment_methods?.includes("stripe"), cod: current.cart.payment_methods?.includes("cod") };
}

export async function wooSession(id: string, change?: Change): Promise<ShopSession> {
  const store = getShopStore();
  const { cartToken, favs: favourites } = await store.read(id);
  if (!cartToken && !change) return emptySession(favourites);

  // An expired token can yield a new empty cart. Resolve keys only on this fresh read.
  let current = await request(cartToken);
  const newCart = change?.kind === "add" && !current.cart.items.length;
  async function remember() {
    await store.update(id, shop => {
      shop.cartToken = current.token;
      shop.lines = [];
      if (newCart && current.cart.items.length) shop.attempt = randomUUID();
    });
  }
  if (change && current.token !== cartToken) await remember();
  async function post(route: string, body: Body) {
    current = await request(current.token, route, body);
    await remember();
  }
  let cartError: string | undefined;
  if (change) {
    const { basket, keys } = await present(current.cart);
    try {
      switch (change.kind) {
        case "add": {
          const previous = basket.lines.find(line => line.variantId === change.variantId);
          if (previous ? previous.quantity >= MAX_QUANTITY : keys.size >= 100) throw new Error();
          await post("/add-item", { id: change.id, quantity: 1 });
          const added = current.cart.items.find(item => item.id === change.id);
          if (added?.quantity !== (previous?.quantity ?? 0) + 1) throw new Error();
          break;
        }
        case "quantity": {
          const key = keys.get(change.variantId);
          if (!key) throw new Error();
          if (change.quantity) await post("/update-item", { key, quantity: change.quantity });
          else await post("/remove-item", { key });
          const updated = current.cart.items.find(item => item.key === key);
          if ((updated?.quantity ?? 0) !== change.quantity) throw new Error();
          break;
        }
        case "clear":
          for (const key of keys.values()) await post("/remove-item", { key });
          break;
        case "delivery": {
          const rate = methods(current.cart).find(rate => rate.method === change.method);
          if (!rate) throw new Error();
          await post("/select-shipping-rate", { package_id: current.cart.shipping_rates[0].package_id, rate_id: rate.rate_id });
          break;
        }
        case "coupon":
          if (change.code === null && basket.discount) await post("/remove-coupon", { code: basket.discount.code });
          else if (change.code && !basket.discount) await post("/apply-coupon", { code: change.code });
          else throw new Error();
      }
    } catch {
      // Never replay a possibly committed write. Recover only the authoritative state.
      current = await request(current.token);
      cartError = change.kind === "coupon"
        ? "Could not update the discount. Check the code, expiry and minimum spend."
        : "Could not confirm that change. Check your basket and available stock.";
    }
  }
  const { basket } = await present(current.cart);
  return { basket, favourites, cartError };
}

export function emptySession(favourites: number[] = []): ShopSession {
  return { favourites, basket: {
    lines: [], currency: "GBP", subtotal: 0, delivery: 0, total: 0, count: 0,
    canCheckout: false, deliveryMethod: "standard", rates: {},
  } };
}

import { wooInternal } from "@/lib/woo-url";
import "server-only";
import { createHash } from "node:crypto";
import { z } from "zod";
import { DELIVERY_METHODS } from "@/features/basket/utils/basket";

const amount = z.int().nonnegative();
const status = z.enum(["pending", "processing", "on-hold", "completed", "cancelled", "failed", "refunded"]);
const order = z.object({
  method: z.enum(["cod", "stripe"]), paid: z.boolean(),
  id: z.string().regex(/^\d+$/), attempt: z.uuid(), createdAt: z.iso.datetime({ offset: true }), status,
  events: z.array(z.object({ status, at: z.iso.datetime({ offset: true }) })),
  customer: z.object({
    name: z.string(), email: z.string(), address: z.string(), city: z.string(), postcode: z.string(),
  }),
  quote: z.object({
    currency: z.literal("GBP"), deliveryMethod: z.enum(DELIVERY_METHODS),
    delivery: amount, subtotal: amount, total: amount,
    discount: z.object({ code: z.string(), amount }).nullish().transform(value => value ?? undefined),
    lines: z.array(z.object({
      productId: amount, variantId: z.string(), variantLabel: z.string(), title: z.string(),
      quantity: z.int().positive(), total: amount,
      image: z.string().transform(path => path.startsWith("/woo-media/") ? path : ""),
    })),
  }),
});

export function ownerHeaders(session: string) {
  return {
    "Content-Type": "application/json",
    "X-Mini-Owner": createHash("sha256").update("ministore-orders:" + session).digest("hex"),
  };
}

export async function wooOrders(session: string, cancel?: string) {
  const response = await fetch(wooInternal + "/wp-json/ministore/v1/orders", {
    method: "POST", cache: "no-store", redirect: "error", signal: AbortSignal.timeout(20000),
    headers: ownerHeaders(session), body: JSON.stringify({ cancel }),
  });
  if (!response.ok) throw new Error("Cannot load orders. Please try again.");
  const result = z.array(order).safeParse(await response.json());
  if (!result.success) throw new Error("Unexpected order data.");
  return result.data;
}

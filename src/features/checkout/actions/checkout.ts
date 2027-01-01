"use server";

import { wooInternal } from "@/lib/woo-url";
import { basketReviewKey } from "@/features/basket/utils/basket";
import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { cardSandbox, purchase } from "../purchase";
import { CheckoutValidationError } from "../utils/checkout";
import { getCurrentSessionId, getShopSession } from "@/features/shop/actions/shop";
import { wooOrders } from "@/features/orders/woo-orders";
import type { CheckoutState } from "../utils/checkout";

export async function beginCheckout(_previous: CheckoutState, form: FormData): Promise<CheckoutState> {
  try {
    const { basket } = await getShopSession();
    if (form.get("review") !== basketReviewKey(basket)) {
      revalidatePath("/", "layout");
      return { error: "Your basket has changed. Review the updated quantities and prices before continuing." };
    }
    if (!basket.canCheckout) {
      revalidatePath("/", "layout");
      return { error: "Check your basket. Some items or delivery options are unavailable." };
    }
  } catch {
    return { error: "We cannot verify your basket. Please try again shortly." };
  }
  revalidatePath("/", "layout");
  redirect("/checkout");
}

export async function placeOrder(_previous: CheckoutState, form: FormData): Promise<CheckoutState> {
  const session = await getCurrentSessionId();
  if (!session) return { error: "Session expired. Return to your basket." };
  let result;
  try {
    result = await purchase(session, form);
  } catch (error) {
    if (error instanceof CheckoutValidationError) return { fieldErrors: error.fieldErrors, error: error.message };
    return { error: "We cannot confirm your order yet. Check your orders before trying again." };
  }
  // Keep the hosted field mounted across a decline or authentication challenge.
  if (result.confirmation) return { confirmation: result.confirmation };
  if (result.error && form.get("method") === "stripe") return { error: result.error };
  revalidatePath("/", "layout");
  if ("id" in result) redirect("/orders/" + result.id);
  return { error: result.error };
}

export async function confirmCard(id: string, intent: string, nonce: string) {
  const session = await getCurrentSessionId();
  const sandbox = cardSandbox();
  if (!session || !sandbox || !/^\d+$/.test(id) || !/^pi_[a-zA-Z0-9]+$/.test(intent)
    || !/^[a-zA-Z0-9]+$/.test(nonce)) redirect("/orders");
  const order = (await wooOrders(session)).find(item => item.id === id && item.method === "stripe");
  if (!order) redirect("/orders");
  if (order.status === "pending") {
    try {
      const response = await fetch(wooInternal + "/?wc-ajax=wc_stripe_update_order_status", {
        method: "POST", cache: "no-store", redirect: "error", signal: AbortSignal.timeout(30000),
        headers: { "X-Ministore-Sandbox": sandbox.session },
        body: new URLSearchParams({ order_id: id, intent_id: intent, _ajax_nonce: nonce }),
      });
      await response.body?.cancel();
    } catch {
      // Always read the owned Woo order again, even after a lost verification reply.
    }
  }
  revalidatePath("/", "layout");
  redirect("/orders/" + id);
}

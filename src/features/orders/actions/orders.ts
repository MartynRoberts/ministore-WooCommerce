"use server";
import { revalidatePath } from "next/cache";
import { getCurrentSessionId } from "@/features/shop/actions/shop";
import { wooOrders } from "../woo-orders";

type Result = { error?: string; success?: string };

export async function cancelOrder(_previous: Result, form: FormData): Promise<Result> {
  const session = await getCurrentSessionId();
  const id = form.get("id");
  if (!session || typeof id !== "string" || !/^\d+$/.test(id)) {
    return { error: "Please return to your order history." };
  }
  try {
    const [order] = await wooOrders(session, id);
    revalidatePath("/", "layout");
    if (order?.id === id && order.status === "cancelled") return { success: "Order cancelled." };
    return { error: "This order cannot be cancelled. Check its current status." };
  } catch {
    return { error: "Unable to confirm cancellation. Refresh your orders before trying again." };
  }
}

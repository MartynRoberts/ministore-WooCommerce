import { wooPublic } from "@/lib/woo-url";
import { redirect } from "next/navigation";

export default function AdminOrders() {
  redirect(wooPublic + "/wp-admin/admin.php?page=wc-orders");
}

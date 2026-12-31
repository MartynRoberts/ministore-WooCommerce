import { redirect } from "next/navigation";

export default function AdminOrders() {
  redirect("http://localhost:8898/wp-admin/admin.php?page=wc-orders");
}

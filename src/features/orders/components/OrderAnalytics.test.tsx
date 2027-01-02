import { render } from "@testing-library/react";
import OrderAnalytics from "./OrderAnalytics";
import { trackEvent } from "@/lib/analytics";

afterEach(() => {
  sessionStorage.clear();
  delete window.umami;
});

test("confirmation reload and later payment are separate, once per tab", () => {
  const track = jest.fn();
  window.umami = { track };
  const props = { orderId: "secret", paid: false, itemCount: 2, deliveryMethod: "standard", paymentStatus: "processing" };
  const view = render(<OrderAnalytics {...props} />);
  view.unmount();
  const next = render(<OrderAnalytics {...props} />);
  next.rerender(<OrderAnalytics {...props} paid />);
  next.unmount();
  render(<OrderAnalytics {...props} paid />);
  expect(track.mock.calls.map(([event]) => event)).toEqual(["order_placed", "payment_confirmed"]);
  expect(JSON.stringify(track.mock.calls)).not.toContain("secret");
});

test("unavailable and failing analytics stay isolated", () => {
  expect(trackEvent("basket_add")).toBe(false);
  window.umami = { track: () => { throw Error("blocked"); } };
  expect(trackEvent("basket_add")).toBe(false);
});

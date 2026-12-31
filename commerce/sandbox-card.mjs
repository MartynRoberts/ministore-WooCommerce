import assert from "node:assert/strict";

// Playwright serves this diagnostic document only inside its isolated browser.
export async function card(page, publishable) {
  await page.route("http://localhost:8898/sandbox-card", route => route.fulfill({
    contentType: "text/html", body: '<div id="card"></div><script src="https://js.stripe.com/v3/"></script>',
  }));
  await page.goto("http://localhost:8898/sandbox-card");
  await page.evaluate(key => {
    window.gateway = window.Stripe(key);
    window.card = window.gateway.elements().create("card", { hidePostalCode: true });
    window.card.mount("#card");
  }, publishable);
  await fillCard(page, "#card", "4000000000003220");
  const method = await page.evaluate(async () => {
    const result = await window.gateway.createPaymentMethod({ type: "card", card: window.card });
    return result.paymentMethod?.id;
  });
  assert(method?.startsWith("pm_"), "Hosted test payment method failed");
  console.log("Stripe-hosted test card ready.");
  return method;
}

export async function fillCard(page, selector, number) {
  const field = page.frameLocator(selector + " iframe[title=\"Secure card payment input frame\"]");
  for (const [name, value] of [["cardnumber",number],["exp-date","1234"],["cvc","123"]]) {
    const input = field.locator('input[name="' + name + '"]');
    await input.click();
    await input.pressSequentially(value);
  }
}

export async function authenticate(page, details, abandon) {
  const action = page.evaluate(async clientSecret => {
    const result = await window.gateway.handleNextAction({ clientSecret });
    return result.paymentIntent?.status || result.error?.code;
  }, details).catch(() => "closed");
  return challenge(page, abandon, action);
}

export async function challenge(page, abandon = false, action) {
  for (let i = 0; i < 100; i++) {
    for (const frame of page.frames()) {
      if (!frame.url().startsWith("https://testmode-acs.stripe.com/")) continue;
      const button = frame.getByRole("button", { name: /^complete( authentication)?$/i }).first();
      if (await button.isVisible()) {
        console.log("Test authentication challenge visible.");
        if (abandon) return page.close();
        // The test ACS paints the controls before its click handler is ready.
        await frame.waitForLoadState("load");
        await page.waitForTimeout(2500);
        await button.click();
        if (action) assert.equal(await Promise.race([action, page.waitForTimeout(30000)]), "succeeded");
        return true;
      }
    }
    await page.waitForTimeout(250);
  }
  throw Error("Stripe challenge unavailable");
}

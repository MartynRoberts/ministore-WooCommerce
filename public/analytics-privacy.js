// Only public, stable route names may leave the storefront.
window.miniStoreBeforeSend = function (type, payload) {
  try {
    const path = new URL(payload.url || location.href, location.href).pathname;
    const confirmation = /^\/orders\/[^/]+\/?$/.test(path);
    if (!confirmation && !/^\/(?:help|products(?:\/[1-9]\d*)?|basket|checkout|favourites)?\/?$/.test(path)) return false;
    const referrer = payload.referrer ? new URL(payload.referrer, location.href) : null;
    return {
      ...payload,
      url: confirmation ? "/orders/confirmation" : path,
      title: confirmation ? "Order confirmation" : path,
      referrer: referrer && /^https?:$/.test(referrer.protocol) ? referrer.origin : "",
    };
  } catch {
    return false;
  }
};

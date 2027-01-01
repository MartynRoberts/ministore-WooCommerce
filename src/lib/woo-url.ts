import "server-only";

export const wooInternal = new URL(process.env.WOO_INTERNAL_URL || "http://127.0.0.1:8898").origin;
export const wooPublic = new URL(process.env.WOO_PUBLIC_URL || "http://localhost:8898").origin;

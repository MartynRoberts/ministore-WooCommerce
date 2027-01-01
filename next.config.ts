import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  allowedDevOrigins: process.env.WOO_PUBLIC_URL ? [new URL(process.env.WOO_PUBLIC_URL).hostname] : [],
  async rewrites() {
    return [{ source: "/woo-media/:path*", destination: new URL(process.env.WOO_INTERNAL_URL || "http://127.0.0.1:8898").origin + "/wp-content/uploads/:path*" }];
  },
};

export default nextConfig;

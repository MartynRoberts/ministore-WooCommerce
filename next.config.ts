import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  async rewrites() {
    return [{ source: "/woo-media/:path*", destination: "http://127.0.0.1:8898/wp-content/uploads/:path*" }];
  },
};

export default nextConfig;

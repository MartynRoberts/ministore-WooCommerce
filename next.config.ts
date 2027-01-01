import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  allowedDevOrigins: process.env.WOO_PUBLIC_URL ? [new URL(process.env.WOO_PUBLIC_URL).hostname] : [],
  async redirects() {
    // Gutenberg falls back to the permalink before the first autosave.
    return [{
      source: "/",
      has: [{ type: "query", key: "preview", value: "true" }],
      destination: "/wp-admin/admin-post.php?action=ministore_preview",
      permanent: false,
    }];
  },
  async headers() {
    return [{
      source: "/home-preview",
      headers: [
        { key: "X-Robots-Tag", value: "noindex, nofollow" },
        { key: "Cache-Control", value: "private, no-store" },
      ],
    }];
  },
  async rewrites() {
    return [{ source: "/woo-media/:path*", destination: new URL(process.env.WOO_INTERNAL_URL || "http://127.0.0.1:8898").origin + "/wp-content/uploads/:path*" }];
  },
};

export default nextConfig;

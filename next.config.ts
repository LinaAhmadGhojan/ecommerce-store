import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  experimental: {
    serverActions: {
      // صور القطع تُصغَّر في المتصفح (~200–400KB للصورة)، لكن زبونة بعشرين قطعة
      // تُرسل دفعة واحدة. الافتراضي 1MB لا يكفي؛ PHP عندنا يقبل حتى 40MB.
      bodySizeLimit: "25mb",
    },
  },
};

export default nextConfig;

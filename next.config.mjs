/** @type {import('next').NextConfig} */
const nextConfig = {
  reactStrictMode: true,
  experimental: {
    // mysql2 must run as a normal Node package on the server, not be bundled.
    serverComponentsExternalPackages: ["mysql2"],
  },
};

export default nextConfig;

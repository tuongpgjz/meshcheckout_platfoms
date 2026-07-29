import type { Metadata } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "MeshCheckout Next.js Example",
  description: "Example integration of MeshCheckout SDK",
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="en">
      <body>{children}</body>
    </html>
  );
}

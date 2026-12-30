"use client";
import { Button } from "@/components/ui/Button";
import { PageContainer } from "@/components/ui/Layout";

export default function CatalogueError() {
  return (
    <PageContainer>
      <h1 className="text-2xl font-bold">Unable to load the shop</h1>
      <p role="alert">Please try again in a moment.</p>
      <Button onClick={() => window.location.reload()}>Try again</Button>
    </PageContainer>
  );
}

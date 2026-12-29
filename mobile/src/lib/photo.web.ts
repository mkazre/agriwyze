export async function photoPart(uri: string): Promise<Blob> {
  return (await fetch(uri)).blob();
}

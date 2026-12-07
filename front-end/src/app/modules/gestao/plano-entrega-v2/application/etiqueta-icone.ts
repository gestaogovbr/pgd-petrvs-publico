/**
 * Normaliza a classe do ícone da etiqueta. Os dados misturam Bootstrap Icons
 * (`bi bi-*`) e Font Awesome (`fa-solid *`/`fas fa-*`). Se não houver prefixo
 * reconhecido, assume Font Awesome solid.
 */
export function iconeEtiqueta(icon: string | undefined | null): string | null {
  if (!icon) return null;
  const normalizado = icon.trim();
  if (normalizado.includes('bi-') || normalizado.includes('fa-') || normalizado.startsWith('fas') || normalizado.startsWith('far')) {
    return normalizado;
  }
  return `fas fa-${normalizado}`;
}

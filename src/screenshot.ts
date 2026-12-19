import type { WidgetConfig } from './types';

let html2canvas: any = null;

export async function loadHtml2Canvas(): Promise<any> {
  if (!html2canvas) {
    const module = await import('html2canvas');
    html2canvas = module.default || module;
  }
  return html2canvas;
}

export async function captureScreenshot(
  element: Element,
  config: WidgetConfig,
  onCaptured: (uri: string) => void,
  onError: (message: string) => void
): Promise<void> {
  const h2c = await loadHtml2Canvas();

  const rect = element.getBoundingClientRect();
  const maxDim = 1920;
  let scale = 1;
  if (rect.width > maxDim || rect.height > maxDim) {
    scale = Math.min(maxDim / rect.width, maxDim / rect.height);
  }

  try {
    const canvas = await h2c(element, { useCORS: true, scale: scale });
    let uri: string;
    try {
      uri = canvas.toDataURL('image/webp', 0.8);
    } catch {
      uri = canvas.toDataURL('image/jpeg', 0.8);
    }
    onCaptured(uri);
  } catch {
    onError(config.strings.screenshotError || 'Screenshot failed');
  }
}

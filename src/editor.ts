import type { WidgetRefs, EditorPayload } from './types';
import { cssEscape } from './utils';
import 'quill/dist/quill.snow.css';

let Quill: any = null;

export async function loadQuill(): Promise<any> {
  if (!Quill) {
    const module = await import('quill');
    Quill = module.default || module;
  }
  return Quill;
}

export function hasRichTextSupport(): boolean {
  return typeof (window as any).Quill === 'function' || Quill !== null;
}

export function initializeRichTextEditors(refs: WidgetRefs, container?: HTMLElement): void {
  if (container) {
    initRichTextEditorsIn(refs, container);
    return;
  }

  refs.richTextEditors = {};
  if (refs.panel) {
    initRichTextEditorsIn(refs, refs.panel);
  }
}

export async function initRichTextEditorsIn(refs: WidgetRefs, container: HTMLElement): Promise<void> {
  if (!hasRichTextSupport() || !container) {
    return;
  }

  const QuillClass = await loadQuill();

  container.querySelectorAll('[data-rich-text-editor]').forEach(function (editorElement) {
    const editorId = editorElement.getAttribute('data-editor-id') || '';
    const toolbarId = editorElement.getAttribute('data-toolbar-id') || '';
    const labelId = editorElement.getAttribute('data-label-id') || '';
    const placeholder = editorElement.getAttribute('data-placeholder') || '';
    const hiddenInput = editorElement
      .closest('.ra-visual-feedback-field')
      ?.querySelector('input[name="content"]') as HTMLInputElement | null;

    const quill = new QuillClass(editorElement, {
      theme: 'snow',
      placeholder: placeholder,
      modules: {
        toolbar: '#' + cssEscape(toolbarId),
        history: {
          userOnly: true,
        },
      },
    });

    const initialContent = editorElement.getAttribute('data-initial-content');

    if (initialContent) {
      quill.root.innerHTML = initialContent;
    }

    const editorRoot = editorElement.querySelector('.ql-editor');

    if (editorRoot) {
      editorRoot.setAttribute('aria-labelledby', labelId);
      editorRoot.setAttribute('aria-multiline', 'true');
    }

    if (hiddenInput) {
      hiddenInput.value = getRichTextHtml(quill);
    }

    quill.on('text-change', function () {
      if (hiddenInput) {
        hiddenInput.value = getRichTextHtml(quill);
      }
    });

    refs.richTextEditors[editorId] = quill;
  });
}

export function getEditorPayload(refs: WidgetRefs, form: HTMLFormElement | null): EditorPayload | null {
  if (!form || !hasRichTextSupport()) {
    return null;
  }

  const editorElement = form.querySelector('[data-rich-text-editor]');

  if (!editorElement) {
    return null;
  }

  const editorId = editorElement.getAttribute('data-editor-id') || '';
  const quill = refs.richTextEditors[editorId];

  if (!quill) {
    return null;
  }

  const html = getRichTextHtml(quill);
  const text = getRichTextText(quill);
  const hiddenInput = form.querySelector('input[name="content"]') as HTMLInputElement | null;

  if (hiddenInput) {
    hiddenInput.value = html;
  }

  return {
    html: html,
    text: text,
  };
}

export function getRichTextHtml(quill: any): string {
  return getRichTextText(quill) ? quill.root.innerHTML : '';
}

export function getRichTextText(quill: any): string {
  return String(quill.getText() || '')
    .replace(/\u00a0/g, ' ')
    .trim();
}

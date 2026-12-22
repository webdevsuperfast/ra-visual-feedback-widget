import type { WidgetRefs, EditorPayload, RichTextHandle } from './types';
import { cssEscape } from './utils';

type LexicalRuntimeModule = typeof import('./lexical-editor');

let lexicalModule: LexicalRuntimeModule | null = null;

export async function loadLexical(): Promise<LexicalRuntimeModule> {
  if (!lexicalModule) {
    lexicalModule = await import('./lexical-editor');
  }
  return lexicalModule;
}

export function hasRichTextSupport(): boolean {
  return lexicalModule !== null;
}

export function disposeRichTextEditors(refs: WidgetRefs): void {
  const handles = Object.values(refs.richTextEditors);
  refs.richTextEditors = {};
  handles.forEach((handle) => {
    handle.dispose();
  });
}

export function initializeRichTextEditors(refs: WidgetRefs, container?: HTMLElement): void {
  if (container) {
    void initRichTextEditorsIn(refs, container);
    return;
  }

  disposeRichTextEditors(refs);
  if (refs.panel) {
    void initRichTextEditorsIn(refs, refs.panel);
  }
}

export async function initRichTextEditorsIn(
  refs: WidgetRefs,
  container: HTMLElement
): Promise<void> {
  if (!container) {
    return;
  }

  let runtime: LexicalRuntimeModule;
  try {
    runtime = await loadLexical();
  } catch {
    // Lexical chunk failed to load: swap rich shells for textareas.
    container.querySelectorAll('[data-rich-text-editor]').forEach((editorElement) => {
      if (!(editorElement instanceof HTMLElement)) {
        return;
      }
      const shell = editorElement.closest('.ra-visual-feedback-rich-text-shell');
      const textarea = container.ownerDocument.createElement('textarea');
      textarea.className = 'ra-visual-feedback-textarea';
      textarea.name = 'content';
      textarea.placeholder = editorElement.getAttribute('data-placeholder') || '';
      textarea.value = editorElement.getAttribute('data-initial-content') || '';
      (shell || editorElement).replaceWith(textarea);
    });
    return;
  }

  container.querySelectorAll('[data-rich-text-editor]').forEach((editorElement) => {
    if (!(editorElement instanceof HTMLElement)) {
      return;
    }

    const editorId = editorElement.getAttribute('data-editor-id') || '';
    const toolbarId = editorElement.getAttribute('data-toolbar-id') || '';
    const labelId = editorElement.getAttribute('data-label-id') || '';
    const placeholder = editorElement.getAttribute('data-placeholder') || '';
    const hiddenInput = editorElement
      .closest('.ra-visual-feedback-field')
      ?.querySelector('input[name="content"]') as HTMLInputElement | null;

    const existing = refs.richTextEditors[editorId];
    if (existing && existing.editor.getRootElement() === editorElement) {
      return;
    }
    if (existing) {
      existing.dispose();
    }

    let toolbarEl: HTMLElement | null = null;
    if (toolbarId) {
      toolbarEl =
        editorElement
          .closest('.ra-visual-feedback-rich-text-shell')
          ?.querySelector<HTMLElement>('#' + cssEscape(toolbarId)) ||
        (container.ownerDocument.getElementById(toolbarId) as HTMLElement | null);
    }

    const handle = runtime.createRichTextEditor(editorElement, editorId, {
      placeholder: placeholder,
      labelId: labelId,
      hiddenInput: hiddenInput,
      toolbarEl: toolbarEl,
      linkPromptLabel:
        editorElement.getAttribute('data-link-prompt-label') || undefined,
      linkInvalidMessage:
        editorElement.getAttribute('data-link-invalid-message') || undefined,
    });

    refs.richTextEditors[editorId] = handle;

    const initialContent = editorElement.getAttribute('data-initial-content');
    if (initialContent) {
      handle.setHtml(initialContent);
    }
  });
}

export function getEditorPayload(
  refs: WidgetRefs,
  form: HTMLFormElement | null
): EditorPayload | null {
  if (!form) {
    return null;
  }

  const editorElement = form.querySelector('[data-rich-text-editor]');
  if (!editorElement) {
    return null;
  }

  const editorId = editorElement.getAttribute('data-editor-id') || '';
  const handle = refs.richTextEditors[editorId];
  if (!handle) {
    return null;
  }

  const html = handle.getHtml();
  const text = handle.getText();
  const hiddenInput = form.querySelector(
    'input[name="content"]'
  ) as HTMLInputElement | null;

  if (hiddenInput) {
    hiddenInput.value = html;
  }

  return {
    html: html,
    text: text,
  };
}

export function getRichTextHtml(handle: RichTextHandle): string {
  return handle.getHtml();
}

export function getRichTextText(handle: RichTextHandle): string {
  return handle.getText();
}

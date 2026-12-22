import {
  buildEditorFromExtensions,
  configExtension,
  defineExtension,
} from '@lexical/extension';
import { ClipboardDOMImportExtension } from '@lexical/clipboard';
import { HistoryExtension } from '@lexical/history';
import { RichTextExtension, $createQuoteNode, $isQuoteNode } from '@lexical/rich-text';
import {
  ListExtension,
  INSERT_ORDERED_LIST_COMMAND,
  INSERT_UNORDERED_LIST_COMMAND,
  $isListNode,
} from '@lexical/list';
import { LinkExtension, TOGGLE_LINK_COMMAND, $isLinkNode } from '@lexical/link';
import { CodeExtension, $createCodeNode, $isCodeNode } from '@lexical/code';
import { $generateHtmlFromNodes, $generateNodesFromDOM } from '@lexical/html';
import { $setBlocksType } from '@lexical/selection';
import { $getNearestBlockElementAncestorOrThrow } from '@lexical/utils';
import {
  $getRoot,
  $getSelection,
  $createParagraphNode,
  $isBlockFullySelected,
  $isElementNode,
  $isRangeSelection,
  $isTextNode,
  FORMAT_TEXT_COMMAND,
} from 'lexical';
import type { BlockType, RichTextHandle, TextFormat } from './types';

export interface CreateRichTextEditorOptions {
  placeholder: string;
  labelId: string;
  hiddenInput: HTMLInputElement | null;
  toolbarEl: HTMLElement | null;
  linkPromptLabel?: string;
  linkInvalidMessage?: string;
}

const THEME = {
  paragraph: 'ra-vfw-p',
  quote: 'ra-vfw-quote',
  code: 'ra-vfw-code',
  link: 'ra-vfw-link',
  text: {
    bold: 'ra-vfw-bold',
    italic: 'ra-vfw-italic',
    underline: 'ra-vfw-underline',
    strikethrough: 'ra-vfw-strikethrough',
    code: 'ra-vfw-inline-code',
  },
  list: {
    ul: 'ra-vfw-ul',
    ol: 'ra-vfw-ol',
    listitem: 'ra-vfw-li',
    listitemChecked: 'ra-vfw-li-checked',
    listitemUnchecked: 'ra-vfw-li-unchecked',
  },
};

function isSafeUrl(rawUrl: string): boolean {
  const url = rawUrl.trim();
  if (!url) {
    return false;
  }
  const lower = url.toLowerCase();
  if (
    lower.startsWith('https:') ||
    lower.startsWith('http:') ||
    lower.startsWith('mailto:') ||
    lower.startsWith('tel:')
  ) {
    return true;
  }
  if (
    url.startsWith('/') ||
    url.startsWith('#') ||
    url.startsWith('?') ||
    url.startsWith('./') ||
    url.startsWith('../')
  ) {
    return true;
  }
  if (/^[a-z0-9-]+(\.[a-z0-9-]+)+([/?#]|$)/i.test(url)) {
    return true;
  }
  return /^[a-z0-9-_]+(\/[\w\-._~%]*)+$/i.test(url);
}

function stripClassAndStyle(html: string): string {
  if (!html) {
    return '';
  }
  const doc = new DOMParser().parseFromString(html, 'text/html');
  doc.body.querySelectorAll('*').forEach((element) => {
    element.removeAttribute('class');
    element.removeAttribute('style');
  });
  return doc.body.innerHTML;
}

function makeAppExtension(editorId: string) {
  const namespace = 'ravfw-' + editorId;
  return defineExtension({
    name: namespace,
    namespace: namespace,
    theme: THEME,
    nodes: [],
    dependencies: [
      RichTextExtension,
      ClipboardDOMImportExtension,
      configExtension(LinkExtension, { validateUrl: isSafeUrl }),
      configExtension(HistoryExtension, { delay: 300 }),
      ListExtension,
      CodeExtension,
    ],
    onError(error: Error) {
      throw error;
    },
  });
}

export function createRichTextEditor(
  rootEl: HTMLElement,
  editorId: string,
  options: CreateRichTextEditorOptions
): RichTextHandle {
  const editor = buildEditorFromExtensions(makeAppExtension(editorId));
  editor.setRootElement(rootEl);
  rootEl.setAttribute('contenteditable', 'true');
  if (!rootEl.hasAttribute('role')) {
    rootEl.setAttribute('role', 'textbox');
  }

  if (options.placeholder) {
    rootEl.setAttribute('aria-placeholder', options.placeholder);
    rootEl.setAttribute('data-placeholder', options.placeholder);
  }
  rootEl.setAttribute('aria-multiline', 'true');
  if (options.labelId) {
    rootEl.setAttribute('aria-labelledby', options.labelId);
  }

  function htmlFromState(): string {
    return stripClassAndStyle($generateHtmlFromNodes(editor));
  }

  function textFromState(): string {
    return String($getRoot().getTextContent() || '')
      .replace(/ /g, ' ')
      .trim();
  }

  function syncToolbarActive(): void {
    const toolbarEl = options.toolbarEl;
    if (!toolbarEl) {
      return;
    }
    let bold = false;
    let italic = false;
    let underline = false;
    let strikethrough = false;
    let isQuote = false;
    let isCode = false;
    let listType = '';
    let isLink = false;

    const selection = $getSelection();
    if ($isRangeSelection(selection)) {
      bold = selection.hasFormat('bold');
      italic = selection.hasFormat('italic');
      underline = selection.hasFormat('underline');
      strikethrough = selection.hasFormat('strikethrough');

      let node: ReturnType<typeof selection.anchor.getNode> | null =
        selection.anchor.getNode();
      while (node) {
        if ($isQuoteNode(node)) {
          isQuote = true;
        }
        if ($isCodeNode(node)) {
          isCode = true;
        }
        if ($isListNode(node) && !listType) {
          listType = node.getListType();
        }
        if ($isLinkNode(node)) {
          isLink = true;
        }
        if ($isElementNode(node) && ($isQuoteNode(node) || $isCodeNode(node))) {
          break;
        }
        node = node.getParent();
      }
    }

    const setActive = (selector: string, active: boolean) => {
      toolbarEl
        .querySelectorAll(selector)
        .forEach((button) => {
          button.classList.toggle('is-active', active);
          button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    };

    setActive('[data-lexical-format="bold"]', bold);
    setActive('[data-lexical-format="italic"]', italic);
    setActive('[data-lexical-format="underline"]', underline);
    setActive('[data-lexical-format="strikethrough"]', strikethrough);
    setActive('[data-lexical-block="quote"]', isQuote);
    setActive('[data-lexical-block="code"]', isCode);
    setActive('[data-lexical-list="ordered"]', listType === 'number');
    setActive('[data-lexical-list="bullet"]', listType === 'bullet');
    setActive('[data-lexical-link]', isLink);
  }

  const unregisterUpdateListener = editor.registerUpdateListener(({ editorState }) => {
    editorState.read(() => {
      if (options.hiddenInput) {
        options.hiddenInput.value = textFromState() ? htmlFromState() : '';
      }
      syncToolbarActive();
    });
  });

  const handle: RichTextHandle = {
    editor: editor,

    dispose() {
      unregisterUpdateListener();
      editor.dispose();
    },

    getHtml() {
      if (!handle.getText()) {
        return '';
      }
      return editor.getEditorState().read(() => htmlFromState());
    },

    getText() {
      return editor.getEditorState().read(() => textFromState());
    },

    setHtml(html: string) {
      editor.update(
        () => {
          const root = $getRoot();
          root.clear();
          if (html && html.trim()) {
            const dom = new DOMParser().parseFromString(html, 'text/html');
            const nodes = $generateNodesFromDOM(editor, dom);
            if (nodes.length) {
              root.append(...nodes);
            }
          }
          if (root.getChildrenSize() === 0) {
            root.append($createParagraphNode());
          }
          const lastChild = root.getLastChild();
          if (lastChild) {
            lastChild.selectEnd();
          }
        },
        { discrete: true }
      );
    },

    dispatchFormat(format: TextFormat) {
      editor.dispatchCommand(FORMAT_TEXT_COMMAND, format);
    },

    toggleList(ordered: boolean) {
      editor.dispatchCommand(
        ordered ? INSERT_ORDERED_LIST_COMMAND : INSERT_UNORDERED_LIST_COMMAND,
        undefined
      );
    },

    toggleBlock(block: BlockType) {
      editor.update(
        () => {
          const selection = $getSelection();
          if (!$isRangeSelection(selection)) {
            return;
          }
          const blockNode = $getNearestBlockElementAncestorOrThrow(
            selection.anchor.getNode()
          );
          if (block === 'quote') {
            $setBlocksType(selection, () =>
              $isQuoteNode(blockNode) ? $createParagraphNode() : $createQuoteNode()
            );
          } else if ($isCodeNode(blockNode)) {
            $setBlocksType(selection, () => $createParagraphNode());
          } else {
            $setBlocksType(selection, () => $createCodeNode());
          }
        },
        { discrete: true }
      );
    },

    toggleLink(url: string | null) {
      editor.dispatchCommand(TOGGLE_LINK_COMMAND, url);
    },

    clearFormatting() {
      editor.update(
        () => {
          const selection = $getSelection();
          if (!$isRangeSelection(selection)) {
            return;
          }

          const anchor = selection.anchor;
          const focus = selection.focus;
          const extractedNodes = selection.extract();

          if (anchor.key === focus.key && anchor.offset === focus.offset) {
            const clearedSelection = $getSelection();
            if ($isRangeSelection(clearedSelection)) {
              clearedSelection.setFormat(0);
              clearedSelection.setStyle('');
            }
            return;
          }

          const postExtractSelection = $getSelection();
          const fullySelectedBlocks = new Map<string, typeof extractedNodes[number]>();
          if ($isRangeSelection(postExtractSelection)) {
            extractedNodes.forEach((node) => {
              if ($isQuoteNode(node) || $isCodeNode(node)) {
                fullySelectedBlocks.set(node.getKey(), node);
                return;
              }
              if ($isTextNode(node)) {
                const block = $getNearestBlockElementAncestorOrThrow(node);
                if (
                  ($isQuoteNode(block) || $isCodeNode(block)) &&
                  !fullySelectedBlocks.has(block.getKey()) &&
                  $isBlockFullySelected(block, postExtractSelection)
                ) {
                  fullySelectedBlocks.set(block.getKey(), block);
                }
              }
            });
          }

          extractedNodes.forEach((node) => {
            if ($isTextNode(node)) {
              node.setFormat(0);
              node.setStyle('');
            }
          });

          fullySelectedBlocks.forEach((block) => {
            if ($isQuoteNode(block)) {
              block.replace($createParagraphNode(), true);
            } else if ($isCodeNode(block)) {
              const paragraph = $createParagraphNode();
              block.getChildren().forEach((child) => {
                paragraph.append(child);
              });
              block.replace(paragraph);
            }
          });

          const clearedSelection = $getSelection();
          if ($isRangeSelection(clearedSelection)) {
            clearedSelection.setFormat(0);
            clearedSelection.setStyle('');
          }
        },
        { discrete: true }
      );
    },
  };

  if (options.toolbarEl) {
    const toolbarEl = options.toolbarEl;

    toolbarEl.addEventListener('mousedown', (event) => {
      const target = event.target as HTMLElement | null;
      if (target && target.closest('button')) {
        event.preventDefault();
      }
    });

    toolbarEl.addEventListener('click', (event) => {
      const target = event.target as HTMLElement | null;
      const button = target ? target.closest<HTMLElement>('button') : null;
      if (!button || !toolbarEl.contains(button)) {
        return;
      }
      event.preventDefault();

      const format = button.getAttribute('data-lexical-format') as TextFormat | null;
      if (format) {
        handle.dispatchFormat(format);
        return;
      }

      const list = button.getAttribute('data-lexical-list');
      if (list === 'ordered' || list === 'bullet') {
        handle.toggleList(list === 'ordered');
        return;
      }

      const block = button.getAttribute('data-lexical-block') as BlockType | null;
      if (block === 'quote' || block === 'code') {
        handle.toggleBlock(block);
        return;
      }

      if (button.hasAttribute('data-lexical-link')) {
        const selection = editor.getEditorState().read(() => {
          const sel = $getSelection();
          if (!$isRangeSelection(sel)) {
            return null;
          }
          let node: ReturnType<typeof sel.anchor.getNode> | null = sel.anchor.getNode();
          while (node) {
            if ($isLinkNode(node)) {
              return true;
            }
            node = node.getParent();
          }
          return false;
        });
        if (selection === null) {
          return;
        }
        if (selection) {
          handle.toggleLink(null);
          return;
        }
        const url = window.prompt(options.linkPromptLabel || 'URL:');
        if (url && url.trim()) {
          const trimmedUrl = url.trim();
          if (!isSafeUrl(trimmedUrl)) {
            if (options.linkInvalidMessage) {
              window.alert(options.linkInvalidMessage);
            }
            return;
          }
          handle.toggleLink(trimmedUrl);
        }
        return;
      }

      if (button.getAttribute('data-lexical-action') === 'clear') {
        handle.clearFormatting();
      }
    });
  }

  handle.setHtml('');
  return handle;
}

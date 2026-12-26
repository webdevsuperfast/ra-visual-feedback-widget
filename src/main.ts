import './style.css';
import type { WidgetConfig, WidgetState, WidgetRefs, Thread } from './types';
import { createInitialState, createInitialRefs } from './state';
import {
  loadThreads as apiLoadThreads,
  uploadFile,
  createThreadRequest,
  createReplyRequest,
  resolveThreadRequest,
  updateThreadRequest,
  deleteThreadRequest,
  updateReplyRequest,
  deleteReplyRequest,
} from './api';
import {
  renderToolbar,
  renderPanel,
  renderMarkers,
  renderPopoverContent,
  getVisibleThreads,
  getActiveThread,
  getDeviceContextKey,
  getAnchorPosition,
  updateAttachmentField,
  renderAttachmentField,
  THREADS_PER_PAGE,
} from './ui';
import {
  initializeRichTextEditors,
  initRichTextEditorsIn,
  disposeRichTextEditors,
  getEditorPayload,
  loadLexical,
} from './editor';
import { captureScreenshot } from './screenshot';
import { escapeHtml, escapeAttribute, roundNumber } from './utils';

const config = (window as any).RAVisualFeedbackWidgetData;

if (!config) {
  throw new Error('Widget config not found');
}

const root = document.getElementById('ra-visual-feedback-root')!;

if (!root || !config.permissions || !config.permissions.canView) {
  throw new Error('Widget root not found or no permission');
}

const state: WidgetState = createInitialState(config);
const refs: WidgetRefs = createInitialRefs();
let noticeTimer: ReturnType<typeof setTimeout> | null = null;
const themeMediaQuery = window.matchMedia
  ? window.matchMedia('(prefers-color-scheme: dark)')
  : null;

// The html2canvas chunk statically imports ./widget.js (bare, without the
// ?ver= enqueue query), so the screenshot dynamic import can load a second
// module graph. Boot only once per page: a second init() would rebuild the
// root DOM and destroy any open popover.
const bootWindow = window as Window & { __rafvwBooted?: boolean };
if (!bootWindow.__rafvwBooted) {
  bootWindow.__rafvwBooted = true;
  init();
}

function init() {
  root.innerHTML = [
    '<div class="ra-visual-feedback-app">',
    '<div class="ra-visual-feedback-toolbar"></div>',
    '<div class="ra-visual-feedback-notice ra-visual-feedback-hidden" role="status" aria-live="polite"></div>',
    '<div class="ra-visual-feedback-highlight" hidden></div>',
    '<div class="ra-visual-feedback-markers"></div>',
    '<div class="ra-visual-feedback-popover" role="dialog" aria-label="' +
      escapeAttribute(config.strings.newComment) +
      '" hidden></div>',
    '<aside class="ra-visual-feedback-panel" role="region" aria-label="' +
      escapeAttribute(config.strings.threads) +
      '"></aside>',
    '</div>',
  ].join('');

  refs.toolbar = root.querySelector('.ra-visual-feedback-toolbar');
  refs.notice = root.querySelector('.ra-visual-feedback-notice');
  refs.highlight = root.querySelector('.ra-visual-feedback-highlight');
  refs.markers = root.querySelector('.ra-visual-feedback-markers');
  refs.popover = root.querySelector('.ra-visual-feedback-popover');
  refs.panel = root.querySelector('.ra-visual-feedback-panel');
  disposeRichTextEditors(refs);
  // Preload the Lexical chunk so the first popover renders rich.
  void loadLexical().catch(() => undefined);

  applyTheme();
  renderToolbar(config, state, refs);
  renderPanel(config, state, refs);
  bindUiEvents();
  bindGlobalEvents();
  loadThreads();
}

function bindUiEvents() {
  root.addEventListener('click', function (event) {
    const target = (event.target as HTMLElement).closest('[data-action]');
    if (!target) return;

    const action = target.getAttribute('data-action');

    if (action === 'set-mode') {
      setMode(target.getAttribute('data-mode'));
      return;
    }

    if (action === 'toggle-panel') {
      state.panelOpen = !state.panelOpen;
      if (!state.panelOpen) {
        state.panelView = 'list';
        state.activeThreadId = 0;
      }
      renderPanel(config, state, refs);
      return;
    }

    if (action === 'toggle-resolved') {
      state.showResolved = !state.showResolved;
      state.listPage = 1;
      renderToolbar(config, state, refs);
      renderPanel(config, state, refs);
      renderMarkers(config, state, refs);
      return;
    }

    if (action === 'threads-prev-page') {
      event.preventDefault();
      if (state.listPage > 1) {
        state.listPage -= 1;
        renderPanel(config, state, refs);
      }
      return;
    }

    if (action === 'threads-next-page') {
      event.preventDefault();
      const totalPages = Math.max(
        1,
        Math.ceil(getVisibleThreads(state).length / THREADS_PER_PAGE)
      );
      if (state.listPage < totalPages) {
        state.listPage += 1;
        renderPanel(config, state, refs);
      }
      return;
    }

    if (action === 'open-thread') {
      state.activeThreadId =
        parseInt(target.getAttribute('data-thread-id') || '0', 10) || 0;
      state.panelView = 'thread';
      state.panelOpen = true;
      state.replyParentId = 0;
      state.editingThreadContent = false;
      state.editingReplyId = 0;
      renderPanel(config, state, refs);
      return;
    }

    if (action === 'back-to-list') {
      state.panelView = 'list';
      state.activeThreadId = 0;
      state.replyParentId = 0;
      state.editingThreadContent = false;
      state.editingReplyId = 0;
      renderPanel(config, state, refs);
      return;
    }

    if (action === 'cancel-compose') {
      cancelCompose();
      return;
    }

    if (action === 'reply-to-reply') {
      state.replyParentId =
        parseInt(target.getAttribute('data-reply-id') || '0', 10) || 0;
      state.panelView = 'thread';
      state.panelOpen = true;
      renderPanel(config, state, refs);
      return;
    }

    if (action === 'clear-reply-target') {
      state.replyParentId = 0;
      renderPanel(config, state, refs);
      return;
    }

    if (action === 'resolve-thread') {
      event.preventDefault();
      resolveThread(parseInt(target.getAttribute('data-thread-id') || '0', 10) || 0);
      return;
    }

    if (action === 'edit-thread') {
      event.preventDefault();
      const editThreadId = parseInt(target.getAttribute('data-thread-id') || '0', 10) || 0;
      const editThread = state.threads.find((t) => t.id === editThreadId);
      if (!editThread || !editThread.canEdit) {
        showNotice(config.strings.cannotEdit, true);
        return;
      }
      state.editingThreadContent = true;
      state.editingReplyId = 0;
      renderPanel(config, state, refs);
      return;
    }

    if (action === 'set-thread-priority') {
      event.preventDefault();
      const priorityThreadId =
        parseInt(target.getAttribute('data-thread-id') || '0', 10) || 0;
      const priorityValue =
        (target.getAttribute('data-priority') || 'normal') as Thread['priority'];
      setThreadPriority(priorityThreadId, priorityValue);
      return;
    }
    if (action === 'delete-thread') {
      event.preventDefault();
      const deleteThreadId = parseInt(target.getAttribute('data-thread-id') || '0', 10) || 0;
      if (window.confirm(config.strings.confirmDeleteThread)) {
        deleteThreadContent(deleteThreadId);
      }
      return;
    }

    if (action === 'edit-reply') {
      event.preventDefault();
      const editReplyId = parseInt(target.getAttribute('data-reply-id') || '0', 10) || 0;
      const activeThread = getActiveThread(state);
      const replyToEdit = activeThread ? findReply(activeThread.replies, editReplyId) : null;
      if (!replyToEdit || !replyToEdit.canEdit) {
        showNotice(config.strings.cannotEdit, true);
        return;
      }
      state.editingReplyId = editReplyId;
      state.editingThreadContent = false;
      renderPanel(config, state, refs);
      return;
    }

    if (action === 'delete-reply') {
      event.preventDefault();
      const deleteReplyThreadId =
        parseInt(target.getAttribute('data-thread-id') || '0', 10) ||
        state.activeThreadId;
      const deleteReplyId = parseInt(target.getAttribute('data-reply-id') || '0', 10) || 0;
      if (window.confirm(config.strings.confirmDeleteReply)) {
        deleteReplyContent(deleteReplyThreadId, deleteReplyId);
      }
      return;
    }

    if (action === 'cancel-edit') {
      event.preventDefault();
      state.editingThreadContent = false;
      state.editingReplyId = 0;
      renderPanel(config, state, refs);
      return;
    }

    if (action === 'remove-file') {
      event.preventDefault();
      state.attachmentFile = null;
      state.pendingAttachment = null;
      state.uploadingAttachment = false;
      updateAttachmentField(config, state, target.closest('.ra-visual-feedback-attachment-field'));
      return;
    }

    if (action === 'apply-custom-device') {
      event.preventDefault();
      const input = refs.toolbar?.querySelector('[data-custom-device-width]') as HTMLInputElement | null;
      if (!input) return;
      const customWidth = parseInt(input.value, 10);
      if (isNaN(customWidth) || customWidth < 240 || customWidth > 9999) return;
      setDeviceMode('Custom', customWidth);
      return;
    }

    if (action === 'toggle-device-dropdown') {
      event.preventDefault();
      event.stopPropagation();
      toggleDeviceDropdown(event);
      return;
    }

    if (action === 'set-device') {
      event.preventDefault();
      const deviceName = target.getAttribute('data-device') || '';
      setDeviceMode(deviceName);
      return;
    }
  });

  root.addEventListener('submit', function (event) {
    const form = event.target as HTMLFormElement;
    const editorPayload = getEditorPayload(refs, form);
    event.preventDefault();

    if (form.matches('[data-form="thread"]')) {
      createThread(new FormData(form), editorPayload);
      return;
    }

    if (form.matches('[data-form="reply"]')) {
      createReply(new FormData(form), editorPayload);
      return;
    }

    if (form.matches('[data-form="edit-thread"]')) {
      const editThreadId = parseInt(form.getAttribute('data-thread-id') || '0', 10) || 0;
      updateThreadContent(new FormData(form), editorPayload, editThreadId);
      return;
    }

    if (form.matches('[data-form="edit-reply"]')) {
      const editReplyThreadId = parseInt(form.getAttribute('data-thread-id') || '0', 10) || 0;
      const editReplyId = parseInt(form.getAttribute('data-reply-id') || '0', 10) || 0;
      updateReplyContent(new FormData(form), editorPayload, editReplyThreadId, editReplyId);
    }
  });

  root.addEventListener('change', function (event) {
    const target = event.target as HTMLInputElement;

    if (!target.matches('.ra-visual-feedback-file-input')) return;

    const file = target.files && target.files[0];
    if (!file) return;

    const maxSize =
      config.upload && config.upload.maxSize
        ? config.upload.maxSize
        : 2097152;

    if (file.size > maxSize) {
      showNotice(config.strings.uploadTooLarge, true);
      target.value = '';
      return;
    }

    const allowedTypes =
      config.upload && config.upload.allowedTypes
        ? config.upload.allowedTypes
        : {};
    const ext = file.name.split('.').pop()?.toLowerCase() || '';

    if (
      Object.keys(allowedTypes).length > 0 &&
      !allowedTypes.hasOwnProperty(ext)
    ) {
      showNotice(config.strings.uploadTypeNotAllowed, true);
      target.value = '';
      return;
    }

    state.attachmentFile = file;
    state.pendingAttachment = null;
    state.uploadingAttachment = false;
    updateAttachmentField(config, state, target.closest('.ra-visual-feedback-attachment-field'));
  });

  root.addEventListener('input', function (event) {
    const target = event.target as HTMLInputElement;
    if (!target.name) return;

    if (target.name === 'author_name') {
      state.guestName = target.value;
    }

    if (target.name === 'author_email') {
      state.guestEmail = target.value;
    }
  });
}

function bindGlobalEvents() {
  document.addEventListener('mousemove', handleCommentHover, true);
  document.addEventListener('click', handleCommentClick, true);
  window.addEventListener('scroll', handleViewportChange, { passive: true });
  window.addEventListener('resize', handleViewportChange);

  document.addEventListener('click', function (event) {
    closeDeviceDropdown();
    if (state.popoverOpen && refs.popover && !refs.popover.contains(event.target as Node) && refs.toolbar && !refs.toolbar.contains(event.target as Node)) {
      cancelCompose();
    }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;

    const dropdown = refs.toolbar?.querySelector('[data-device-dropdown]');
    if (dropdown && !dropdown.classList.contains('ra-visual-feedback-hidden')) {
      closeDeviceDropdown();
      return;
    }
    if (state.popoverOpen) {
      cancelCompose();
      return;
    }
    if (state.panelOpen) {
      state.panelOpen = false;
      state.panelView = 'list';
      state.activeThreadId = 0;
      renderPanel(config, state, refs);
    }
  });

  if (themeMediaQuery) {
    if (themeMediaQuery.addEventListener) {
      themeMediaQuery.addEventListener('change', applyTheme);
    } else if ((themeMediaQuery as any).addListener) {
      (themeMediaQuery as any).addListener(applyTheme);
    }
  }
}

function handleViewportChange() {
  renderMarkers(config, state, refs);
  updateHighlight();
}

function setMode(mode: string | null) {
  if (
    mode === 'comment' &&
    config.permissions &&
    !config.permissions.canComment
  ) {
    state.mode = 'navigate';
    showNotice(config.strings.loginRequired, true);
    renderToolbar(config, state, refs);
    return;
  }

  state.mode = mode === 'comment' ? 'comment' : 'navigate';
  if (state.mode === 'comment') {
    showNotice(config.strings.clickElementPrompt);
    document.body.classList.add('ra-visual-feedback-comment-mode');
  } else {
    hideNotice();
    state.hoveredElement = null;
    state.selectedAnchor = null;
    document.body.classList.remove('ra-visual-feedback-comment-mode');
    hideHighlight();
    if (state.popoverOpen) {
      closePopover();
    }
  }
  renderToolbar(config, state, refs);
}

function applyTheme() {
  let theme = config.defaultTheme || 'system';
  if (theme === 'system') {
    theme = themeMediaQuery && themeMediaQuery.matches ? 'dark' : 'light';
  }
  root.setAttribute('data-theme', theme);
}

function handleCommentHover(event: MouseEvent) {
  if (state.mode !== 'comment') return;

  const element = getValidTarget(event.target as Node);
  if (!element) {
    state.hoveredElement = null;
    hideHighlight();
    return;
  }

  state.hoveredElement = element;
  updateHighlight();
}

function handleCommentClick(event: MouseEvent) {
  if (state.mode !== 'comment') return;

  if (state.popoverOpen) return;

  if (root.contains(event.target as Node)) return;

  const element = getValidTarget(event.target as Node);
  if (!element) return;

  event.preventDefault();
  event.stopPropagation();

  state.selectedAnchor = captureAnchor(element, event);
  state.capturingScreenshot = true;
  captureScreenshot(
    element,
    config,
    (uri) => {
      state.screenshotUri = uri;
      state.capturingScreenshot = false;
    },
    (message) => {
      state.capturingScreenshot = false;
      showNotice(message, true);
    }
  );
  showPopover(event.clientX, event.clientY);
}

function updateHighlight() {
  if (!state.hoveredElement || state.mode !== 'comment' || !refs.highlight) {
    hideHighlight();
    return;
  }

  const rect = state.hoveredElement.getBoundingClientRect();
  refs.highlight.hidden = false;
  refs.highlight.style.top = rect.top + 'px';
  refs.highlight.style.left = rect.left + 'px';
  refs.highlight.style.width = rect.width + 'px';
  refs.highlight.style.height = rect.height + 'px';
}

function hideHighlight() {
  if (refs.highlight) refs.highlight.hidden = true;
}

function showPopover(x: number, y: number) {
  if (state.popoverOpen) {
    closePopover();
  }

  state.panelOpen = false;
  state.panelView = 'list';
  state.activeThreadId = 0;
  state.mode = 'navigate';
  document.body.classList.remove('ra-visual-feedback-comment-mode');
  hideHighlight();
  renderToolbar(config, state, refs);
  renderPanel(config, state, refs);
  renderPopoverContent(config, state, refs);
  if (refs.popover) {
    refs.popover.hidden = false;
    state.popoverOpen = true;
    initRichTextEditorsIn(refs, refs.popover);
    positionPopover(refs.popover, x, y);
  }
}

function closePopover() {
  if (refs.popover) {
    const popover = refs.popover;
    Object.entries(refs.richTextEditors).forEach(([editorId, handle]) => {
      const rootEl = handle.editor.getRootElement();
      if (rootEl && popover.contains(rootEl)) {
        handle.dispose();
        delete refs.richTextEditors[editorId];
      }
    });
    refs.popover.hidden = true;
    refs.popover.innerHTML = '';
  }
  state.popoverOpen = false;
}

function cancelCompose() {
  closePopover();
  state.selectedAnchor = null;
  state.replyParentId = 0;
  state.attachmentFile = null;
  state.pendingAttachment = null;
  state.screenshotUri = null;
  state.capturingScreenshot = false;
  state.panelView = 'list';
  if (!state.threads.length) {
    state.panelOpen = false;
  }
  state.mode = 'navigate';
  document.body.classList.remove('ra-visual-feedback-comment-mode');
  hideHighlight();
  hideNotice();
  renderToolbar(config, state, refs);
  renderPanel(config, state, refs);
}

function positionPopover(el: HTMLElement, x: number, y: number) {
  const margin = 16;
  const offset = 18;

  const elWidth = el.offsetWidth;
  const elHeight = el.offsetHeight;

  let left: number;
  const spaceRight = window.innerWidth - x - margin;
  const spaceLeft = x - margin;

  if (spaceRight >= elWidth + offset) {
    left = x + offset;
  } else if (spaceLeft >= elWidth + offset) {
    left = x - elWidth - offset;
  } else if (spaceRight > spaceLeft) {
    left = x + offset;
    if (left + elWidth + margin > window.innerWidth) {
      left = window.innerWidth - elWidth - margin;
    }
  } else {
    left = x - elWidth - offset;
    if (left < margin) {
      left = margin;
    }
  }

  let top: number;
  const spaceBelow = window.innerHeight - y - margin;
  const spaceAbove = y - margin;

  if (spaceBelow >= elHeight + offset) {
    top = y + offset;
  } else if (spaceAbove >= elHeight + offset) {
    top = y - elHeight - offset;
  } else if (spaceBelow > spaceAbove) {
    top = y + offset;
    if (top + elHeight + margin > window.innerHeight) {
      top = window.innerHeight - elHeight - margin;
    }
  } else {
    top = y - elHeight - offset;
    if (top < margin) {
      top = margin;
    }
  }

  left = Math.max(margin, Math.round(left));
  top = Math.max(margin, Math.round(top));

  el.style.left = left + 'px';
  el.style.top = top + 'px';

  const popoverRect = el.getBoundingClientRect();

  const arrowDir = y < popoverRect.top ? 'top' : 'bottom';
  el.setAttribute('data-arrow', arrowDir);

  const arrowX = x - popoverRect.left;
  const clampedArrowX = Math.max(20, Math.min(arrowX, popoverRect.width - 20));
  el.style.setProperty('--ra-visual-feedback-popover-arrow-x', Math.round(clampedArrowX) + 'px');
}

function captureAnchor(element: Element, event: MouseEvent) {
  const rect = element.getBoundingClientRect();
  const anchorX = event.pageX;
  const anchorY = event.pageY;

  return {
    selector: buildSelector(element),
    anchorX: Math.round(anchorX * 100) / 100,
    anchorY: Math.round(anchorY * 100) / 100,
    offsetX: rect.width
      ? roundNumber((event.clientX - rect.left) / rect.width, 4)
      : 0,
    offsetY: rect.height
      ? roundNumber((event.clientY - rect.top) / rect.height, 4)
      : 0,
  };
}

function buildSelector(element: Element): string {
  if (element.id) {
    return '#' + (window.CSS?.escape?.(element.id) || element.id.replace(/([^a-zA-Z0-9_-])/g, '\\$1'));
  }

  const path: string[] = [];
  let current: Element | null = element;
  while (current && current.nodeType === 1 && current !== document.body) {
    const segment = current.tagName.toLowerCase();
    let siblingIndex = 1;
    let sibling: Element | null = current;
    while ((sibling = sibling.previousElementSibling)) {
      if (sibling.tagName === current.tagName) {
        siblingIndex++;
      }
    }
    path.unshift(segment + ':nth-of-type(' + siblingIndex + ')');
    current = current.parentElement;
  }

  return 'body > ' + path.join(' > ');
}

function getValidTarget(node: Node | null): Element | null {
  let element: Element | null =
    node && node.nodeType === 1 ? (node as Element) : node ? node.parentElement : null;
  while (element) {
    if (root.contains(element)) {
      return null;
    }

    const tagName = element.tagName ? element.tagName.toLowerCase() : '';
    if (
      ['html', 'body', 'script', 'style', 'meta', 'link', 'head', 'noscript'].indexOf(tagName) !== -1
    ) {
      element = element.parentElement;
      continue;
    }

    return element;
  }

  return null;
}

function loadThreads() {
  showNotice(config.strings.loading);
  apiLoadThreads(config)
    .then(function (threads) {
      state.threads = threads;
      hideNotice();
      renderToolbar(config, state, refs);
      renderPanel(config, state, refs);
      renderMarkers(config, state, refs);
    })
    .catch(function (error) {
      showNotice(error.message || config.strings.networkError, true);
    });
}

function createThread(formData: FormData, editorPayload: { html: string; text: string } | null) {
  if (config.permissions && !config.permissions.canComment) {
    showNotice(config.strings.loginRequired, true);
    return;
  }

  if (!state.selectedAnchor) return;

  const content = editorPayload
    ? editorPayload.html
    : (formData.get('content') || '').toString().trim();
  const contentText = editorPayload ? editorPayload.text : content;
  const authorName = (formData.get('author_name') || state.guestName || '')
    .toString()
    .trim();
  const authorEmail = (formData.get('author_email') || state.guestEmail || '')
    .toString()
    .trim();

  if (!contentText) {
    showNotice(config.strings.commentRequired, true);
    return;
  }

  if (!(config.currentUser && config.currentUser.isLoggedIn) && !authorName) {
    showNotice(config.strings.guestNameRequired, true);
    return;
  }

  state.busy = true;

  if (state.popoverOpen && refs.popover) {
    const busyBtn = refs.popover.querySelector('.ra-visual-feedback-submit') as HTMLButtonElement | null;
    if (busyBtn) busyBtn.disabled = true;
  }

  renderPanel(config, state, refs);

  const uploadPromise = state.attachmentFile
    ? (function () {
        state.uploadingAttachment = true;
        renderPanel(config, state, refs);
        return uploadFile(config, state.attachmentFile!);
      })()
    : Promise.resolve(null);

  uploadPromise
    .then(function (attachment) {
      if (attachment) {
        state.pendingAttachment = {
          attachmentUrl: attachment.attachment_url,
          attachmentId: attachment.attachment_id,
        };
      }

      state.uploadingAttachment = false;

      const attachmentUrl = attachment ? attachment.attachment_url : '';
      const attachmentId = attachment ? attachment.attachment_id : 0;

      return createThreadRequest(config, {
        selector: state.selectedAnchor!.selector,
        anchorX: state.selectedAnchor!.anchorX,
        anchorY: state.selectedAnchor!.anchorY,
        offsetX: state.selectedAnchor!.offsetX,
        offsetY: state.selectedAnchor!.offsetY,
        content,
        authorName,
        authorEmail,
        attachmentUrl,
        attachmentId,
        screenshotUri: state.screenshotUri || '',
        deviceContext: getDeviceContextKey(state),
      });
    })
    .then(function (thread) {
      upsertThread(thread);
      closePopover();
      state.selectedAnchor = null;
      state.attachmentFile = null;
      state.pendingAttachment = null;
      state.screenshotUri = null;
      state.capturingScreenshot = false;
      state.busy = false;
      state.mode = 'navigate';
      document.body.classList.remove('ra-visual-feedback-comment-mode');
      state.activeThreadId = 0;
      state.panelView = 'list';
      state.panelOpen = true;
      state.listPage = 1;
      showNotice(config.strings.commentSaved);
      renderToolbar(config, state, refs);
      renderPanel(config, state, refs);
      renderMarkers(config, state, refs);
    })
    .catch(function (error) {
      state.busy = false;
      state.uploadingAttachment = false;
      if (state.popoverOpen && refs.popover) {
        const errBtn = refs.popover.querySelector('.ra-visual-feedback-submit') as HTMLButtonElement | null;
        if (errBtn) errBtn.disabled = false;
      }
      showNotice(error.message || config.strings.networkError, true);
      renderPanel(config, state, refs);
    });
}

function createReply(formData: FormData, editorPayload: { html: string; text: string } | null) {
  if (config.permissions && !config.permissions.canComment) {
    showNotice(config.strings.loginRequired, true);
    return;
  }

  const thread = getActiveThread(state);
  if (!thread) return;

  const content = editorPayload
    ? editorPayload.html
    : (formData.get('content') || '').toString().trim();
  const contentText = editorPayload ? editorPayload.text : content;
  const authorName = (formData.get('author_name') || state.guestName || '')
    .toString()
    .trim();
  const authorEmail = (formData.get('author_email') || state.guestEmail || '')
    .toString()
    .trim();

  if (!contentText) {
    showNotice(config.strings.commentRequired, true);
    return;
  }

  if (!(config.currentUser && config.currentUser.isLoggedIn) && !authorName) {
    showNotice(config.strings.guestNameRequired, true);
    return;
  }

  state.busy = true;
  renderPanel(config, state, refs);

  const uploadPromise = state.attachmentFile
    ? (function () {
        state.uploadingAttachment = true;
        renderPanel(config, state, refs);
        return uploadFile(config, state.attachmentFile!);
      })()
    : Promise.resolve(null);

  uploadPromise
    .then(function (attachment) {
      if (attachment) {
        state.pendingAttachment = {
          attachmentUrl: attachment.attachment_url,
          attachmentId: attachment.attachment_id,
        };
      }

      state.uploadingAttachment = false;

      const attachmentUrl = attachment ? attachment.attachment_url : '';
      const attachmentId = attachment ? attachment.attachment_id : 0;

      return createReplyRequest(config, thread.id, {
        content,
        parentReplyId: state.replyParentId,
        authorName,
        authorEmail,
        attachmentUrl,
        attachmentId,
        screenshotUri: state.screenshotUri || '',
      });
    })
    .then(function (updatedThread) {
      upsertThread(updatedThread);
      state.busy = false;
      state.replyParentId = 0;
      state.attachmentFile = null;
      state.pendingAttachment = null;
      state.screenshotUri = null;
      state.capturingScreenshot = false;
      showNotice(config.strings.replySaved);
      renderToolbar(config, state, refs);
      renderPanel(config, state, refs);
    })
    .catch(function (error) {
      state.busy = false;
      state.uploadingAttachment = false;
      showNotice(error.message || config.strings.networkError, true);
      renderPanel(config, state, refs);
    });
}

function resolveThread(threadId: number) {
  const thread = state.threads.find((t) => t.id === threadId);
  if (!thread || !thread.canResolve) {
    showNotice(config.strings.cannotResolve, true);
    return;
  }

  resolveThreadRequest(config, threadId)
    .then(function (updatedThread) {
      upsertThread(updatedThread);
      showNotice(config.strings.resolvedSaved);
      renderToolbar(config, state, refs);
      renderPanel(config, state, refs);
      renderMarkers(config, state, refs);
    })
    .catch(function (error) {
      showNotice(error.message || config.strings.networkError, true);
    });
}

function findReply(replies: Thread['replies'], replyId: number): Thread['replies'][number] | null {
  for (const reply of replies) {
    if (reply.id === replyId) {
      return reply;
    }
    if (reply.children && reply.children.length) {
      const found = findReply(reply.children, replyId);
      if (found) {
        return found;
      }
    }
  }
  return null;
}

function getEditContent(formData: FormData, editorPayload: { html: string; text: string } | null): string {
  return editorPayload
    ? editorPayload.html
    : (formData.get('content') || '').toString().trim();
}

function updateThreadContent(
  formData: FormData,
  editorPayload: { html: string; text: string } | null,
  threadId: number
) {
  const thread = state.threads.find((t) => t.id === threadId);
  if (!thread || !thread.canEdit) {
    showNotice(config.strings.cannotEdit, true);
    return;
  }

  const content = getEditContent(formData, editorPayload);

  if (!content) {
    showNotice(config.strings.commentRequired, true);
    return;
  }

  state.busy = true;
  renderPanel(config, state, refs);

  updateThreadRequest(config, threadId, content)
    .then(function (updatedThread) {
      upsertThread(updatedThread);
      state.busy = false;
      state.editingThreadContent = false;
      showNotice(config.strings.commentUpdated);
      renderToolbar(config, state, refs);
      renderPanel(config, state, refs);
      renderMarkers(config, state, refs);
    })
    .catch(function (error) {
      state.busy = false;
      showNotice(error.message || config.strings.networkError, true);
      renderPanel(config, state, refs);
    });
}

function setThreadPriority(threadId: number, priority: Thread['priority']) {
  const thread = state.threads.find((t) => t.id === threadId);
  if (!thread || !thread.canEdit || !priority) {
    showNotice(config.strings.cannotEdit, true);
    return;
  }

  if ((thread.priority || 'normal') === priority) {
    return;
  }

  state.busy = true;
  renderPanel(config, state, refs);

  updateThreadRequest(config, threadId, undefined, priority)
    .then(function (updatedThread) {
      upsertThread(updatedThread);
      state.busy = false;
      showNotice(config.strings.priorityUpdated);
      renderToolbar(config, state, refs);
      renderPanel(config, state, refs);
      renderMarkers(config, state, refs);
    })
    .catch(function (error) {
      state.busy = false;
      showNotice(error.message || config.strings.networkError, true);
      renderPanel(config, state, refs);
    });
}
function updateReplyContent(
  formData: FormData,
  editorPayload: { html: string; text: string } | null,
  threadId: number,
  replyId: number
) {
  const thread = state.threads.find((t) => t.id === threadId);
  const reply = thread ? findReply(thread.replies, replyId) : null;
  if (!reply || !reply.canEdit) {
    showNotice(config.strings.cannotEdit, true);
    return;
  }

  const content = getEditContent(formData, editorPayload);

  if (!content) {
    showNotice(config.strings.commentRequired, true);
    return;
  }

  state.busy = true;
  renderPanel(config, state, refs);

  updateReplyRequest(config, threadId, replyId, content)
    .then(function (updatedThread) {
      upsertThread(updatedThread);
      state.busy = false;
      state.editingReplyId = 0;
      showNotice(config.strings.commentUpdated);
      renderToolbar(config, state, refs);
      renderPanel(config, state, refs);
    })
    .catch(function (error) {
      state.busy = false;
      showNotice(error.message || config.strings.networkError, true);
      renderPanel(config, state, refs);
    });
}

function deleteThreadContent(threadId: number) {
  const thread = state.threads.find((t) => t.id === threadId);
  if (!thread || !thread.canDelete) {
    showNotice(config.strings.cannotEdit, true);
    return;
  }

  deleteThreadRequest(config, threadId)
    .then(function () {
      state.threads = state.threads.filter((t) => t.id !== threadId);
      state.editingThreadContent = false;
      state.editingReplyId = 0;
      if (state.activeThreadId === threadId) {
        state.activeThreadId = 0;
        state.panelView = 'list';
      }
      showNotice(config.strings.commentDeleted);
      renderToolbar(config, state, refs);
      renderPanel(config, state, refs);
      renderMarkers(config, state, refs);
    })
    .catch(function (error) {
      showNotice(error.message || config.strings.networkError, true);
    });
}

function deleteReplyContent(threadId: number, replyId: number) {
  const thread = state.threads.find((t) => t.id === threadId);
  const reply = thread ? findReply(thread.replies, replyId) : null;
  if (!reply || !reply.canDelete) {
    showNotice(config.strings.cannotEdit, true);
    return;
  }

  deleteReplyRequest(config, threadId, replyId)
    .then(function (updatedThread) {
      upsertThread(updatedThread);
      if (state.editingReplyId === replyId) {
        state.editingReplyId = 0;
      }
      showNotice(config.strings.commentDeleted);
      renderToolbar(config, state, refs);
      renderPanel(config, state, refs);
    })
    .catch(function (error) {
      showNotice(error.message || config.strings.networkError, true);
    });
}

function upsertThread(thread: Thread) {
  let replaced = false;
  state.threads = state.threads.map(function (item) {
    if (item.id === thread.id) {
      replaced = true;
      return thread;
    }
    return item;
  });

  if (!replaced) {
    state.threads.push(thread);
  }
}

function showNotice(message: string, isError?: boolean) {
  if (noticeTimer) {
    clearTimeout(noticeTimer);
    noticeTimer = null;
  }
  state.notice = { message, isError: !!isError };
  if (refs.notice) {
    refs.notice.classList.remove('ra-visual-feedback-hidden');
    refs.notice.classList.toggle('is-error', !!isError);
    refs.notice.setAttribute('aria-live', isError ? 'assertive' : 'polite');
    refs.notice.textContent = message;
    if (!isError) {
      noticeTimer = setTimeout(hideNotice, 5000);
    }
  }
}

function hideNotice() {
  if (noticeTimer) {
    clearTimeout(noticeTimer);
    noticeTimer = null;
  }
  state.notice = null;
  if (refs.notice) {
    refs.notice.textContent = '';
    refs.notice.classList.add('ra-visual-feedback-hidden');
    refs.notice.classList.remove('is-error');
  }
}

function setDeviceMode(deviceName: string, customWidth?: number) {
  closeDeviceDropdown();
  state.listPage = 1;

  if (!deviceName) {
    if (state.deviceMode) {
      unwrapBodyContent();
      state.deviceMode = null;
      document.documentElement.classList.remove('ra-visual-feedback-device-active');
    }
    renderToolbar(config, state, refs);
    renderPanel(config, state, refs);
    renderMarkers(config, state, refs);
    return;
  }

  const isCustom = deviceName === 'Custom';
  let preset = isCustom
    ? {
        name: (customWidth || 0) + 'px',
        width: customWidth || 0,
        icon: 'smartphone',
        isCustom: true,
      }
    : null;

  if (!isCustom) {
    const presets = [
      { name: 'Wide Desktop', width: 1920, icon: 'desktop', isCustom: false },
      { name: 'Large Desktop', width: 1440, icon: 'desktop', isCustom: false },
      { name: 'Tablet', width: 768, icon: 'tablet', isCustom: false },
      { name: 'Mobile', width: 320, icon: 'smartphone', isCustom: false },
    ];
    for (let i = 0; i < presets.length; i++) {
      if (presets[i].name === deviceName) {
        preset = presets[i];
        break;
      }
    }
  }

  if (!preset) return;

  if (state.deviceMode && state.deviceMode.preset.name === preset.name) {
    unwrapBodyContent();
    state.deviceMode = null;
    document.documentElement.classList.remove('ra-visual-feedback-device-active');
    renderToolbar(config, state, refs);
    renderPanel(config, state, refs);
    renderMarkers(config, state, refs);
    return;
  }

  if (state.deviceMode) {
    unwrapBodyContent();
  }

  state.deviceMode = { preset };
  wrapBodyContent(preset.width);
  document.documentElement.classList.add('ra-visual-feedback-device-active');
  renderToolbar(config, state, refs);
  renderPanel(config, state, refs);
  renderMarkers(config, state, refs);
}

function wrapBodyContent(width: number) {
  document.documentElement.style.setProperty('--ra-visual-feedback-device-width', String(width) + 'px');
  document.body.style.maxWidth = String(width) + 'px';
  document.body.style.marginLeft = 'auto';
  document.body.style.marginRight = 'auto';
}

function unwrapBodyContent() {
  document.body.style.maxWidth = '';
  document.body.style.marginLeft = '';
  document.body.style.marginRight = '';
  document.documentElement.style.removeProperty('--ra-visual-feedback-device-width');
}

function closeDeviceDropdown() {
  const dropdown = refs.toolbar?.querySelector('[data-device-dropdown]');
  if (dropdown) {
    dropdown.classList.add('ra-visual-feedback-hidden');
  }
  setDeviceDropdownExpanded(false);
}

function toggleDeviceDropdown(event: Event) {
  event.stopPropagation();
  const dropdown = refs.toolbar?.querySelector('[data-device-dropdown]');
  if (!dropdown) return;
  dropdown.classList.toggle('ra-visual-feedback-hidden');
  setDeviceDropdownExpanded(
    !dropdown.classList.contains('ra-visual-feedback-hidden')
  );
}

function setDeviceDropdownExpanded(expanded: boolean) {
  const button = refs.toolbar?.querySelector('[data-action="toggle-device-dropdown"]');
  button?.setAttribute('aria-expanded', expanded ? 'true' : 'false');
}

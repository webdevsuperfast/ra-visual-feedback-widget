import type { WidgetConfig, WidgetState, WidgetRefs, Thread, Reply, DevicePreset } from './types';
import { disposeRichTextEditors, initializeRichTextEditors } from './editor';
import {
  escapeHtml,
  escapeAttribute,
  iconMarkup,
  contentWithIcon,
  actionButtonMarkup,
  iconButtonMarkup,
  buttonMarkup,
  formatDate,
  getCommentExcerpt,
  renderCommentContentMarkup,
  renderAttachmentMarkup,
  renderScreenshotMarkup,
} from './utils';

export const THREADS_PER_PAGE = 10;

const devicePresets: DevicePreset[] = [
  { name: 'Wide Desktop', width: 1920, icon: 'desktop', isCustom: false },
  { name: 'Large Desktop', width: 1440, icon: 'desktop', isCustom: false },
  { name: 'Tablet', width: 768, icon: 'tablet', isCustom: false },
  { name: 'Mobile', width: 320, icon: 'smartphone', isCustom: false },
];

export function renderToolbar(config: WidgetConfig, state: WidgetState, refs: WidgetRefs): void {
  if (!refs.toolbar) return;

  const visibleCount = getVisibleThreads(state).length;
  refs.toolbar.innerHTML = [
    '<div class="ra-visual-feedback-toolbar__group">',
    buttonMarkup(
      config.strings.navigateMode,
      'set-mode',
      state.mode === 'navigate',
      { mode: 'navigate' },
      'admin-site-alt3',
      { iconOnly: true }
    ),
    config.permissions.canComment
      ? buttonMarkup(
          config.strings.commentMode,
          'set-mode',
          state.mode === 'comment',
          { mode: 'comment' },
          'format-chat',
          { iconOnly: true }
        )
      : '',
    '</div>',
    '<div class="ra-visual-feedback-toolbar__group">',
    actionButtonMarkup(
      'ra-visual-feedback-ghost-button',
      'toggle-panel',
      config.strings.threads,
      'admin-comments',
      {},
      {
        iconOnly: true,
        count: visibleCount,
        extraClass: 'ra-visual-feedback-button--with-badge',
        expanded: state.panelOpen,
      }
    ),
    actionButtonMarkup(
      'ra-visual-feedback-ghost-button',
      'toggle-resolved',
      config.strings.showResolved,
      state.showResolved ? 'visibility' : 'hidden',
      {},
      {
        iconOnly: true,
        active: state.showResolved,
        pressed: state.showResolved,
      }
    ),
    '</div>',
    '<div class="ra-visual-feedback-toolbar__group">',
    renderDeviceToggle(state),
    '</div>',
  ].join('');
}

function renderDeviceToggle(state: WidgetState): string {
  const current = state.deviceMode;
  const label = current ? current.preset.name : 'Responsive';
  const icon = current ? current.preset.icon : 'desktop';

  return [
    '<div class="ra-visual-feedback-device-wrapper">',
    actionButtonMarkup(
      'ra-visual-feedback-ghost-button',
      'toggle-device-dropdown',
      label,
      icon,
      {},
      { iconOnly: true, expanded: false }
    ),
    '<div class="ra-visual-feedback-device-dropdown ra-visual-feedback-hidden" data-device-dropdown>',
    devicePresets
      .map(function (preset) {
        const isActive = current && current.preset.name === preset.name;
        return [
          '<button type="button" class="ra-visual-feedback-device-option',
          isActive ? ' is-active' : '',
          '" data-action="set-device" data-device="',
          preset.name,
          '" data-width="',
          String(preset.width),
          '">',
          iconMarkup(preset.icon, 'ra-visual-feedback-device-option__icon'),
          '<span class="ra-visual-feedback-device-option__label">',
          preset.name,
          '</span>',
          '<span class="ra-visual-feedback-device-option__width">',
          String(preset.width),
          'px</span>',
          '</button>',
        ].join('');
      })
      .join(''),
    '<div class="ra-visual-feedback-device-separator"></div>',
    '<div class="ra-visual-feedback-device-custom">',
    '<div class="ra-visual-feedback-device-custom__row">',
    '<input type="number" class="ra-visual-feedback-device-custom__input" data-custom-device-width placeholder="Custom" min="240" max="9999" value="',
    current && current.preset.isCustom ? String(current.preset.width) : '',
    '" />',
    '<span class="ra-visual-feedback-device-custom__suffix">px</span>',
    '<button type="button" class="ra-visual-feedback-device-custom__apply" data-action="apply-custom-device">',
    'Apply',
    '</button>',
    '</div>',
    '<div class="ra-visual-feedback-device-custom__hint">Enter width 240-9999px</div>',
    '</div>',
    '<div class="ra-visual-feedback-device-separator"></div>',
    '<button type="button" class="ra-visual-feedback-device-option',
    !current ? ' is-active' : '',
    '" data-action="set-device" data-device="">',
    iconMarkup('editor-expand', 'ra-visual-feedback-device-option__icon'),
    '<span class="ra-visual-feedback-device-option__label">Full width</span>',
    '</button>',
    '</div>',
    '</div>',
  ].join('');
}

export function renderPanel(config: WidgetConfig, state: WidgetState, refs: WidgetRefs): void {
  if (!refs.panel) return;

  refs.panel.classList.toggle('is-open', !!state.panelOpen);

  if (!state.panelOpen) {
    if (!state.popoverOpen) {
      disposeRichTextEditors(refs);
    }
    refs.panel.innerHTML = '';
    return;
  }

  if (state.panelView === 'thread' && getActiveThread(state)) {
    renderThreadPanel(config, state, refs);
    return;
  }

  renderListPanel(config, state, refs);
}

function renderListPanel(config: WidgetConfig, state: WidgetState, refs: WidgetRefs): void {
  if (!refs.panel) return;

  const threads = getVisibleThreads(state);
  const totalPages = Math.max(1, Math.ceil(threads.length / THREADS_PER_PAGE));

  if (state.listPage > totalPages) {
    state.listPage = totalPages;
  }

  if (state.listPage < 1) {
    state.listPage = 1;
  }

  const startIndex = (state.listPage - 1) * THREADS_PER_PAGE;
  const pageThreads = threads.slice(startIndex, startIndex + THREADS_PER_PAGE);
  const body = threads.length
    ? '<div class="ra-visual-feedback-thread-list">' +
      pageThreads.map((t, i) => renderThreadCard(config, t, startIndex + i)).join('') +
      '</div>' +
      renderListPagination(config, state, totalPages)
    : '<div class="ra-visual-feedback-empty">' +
      escapeHtml(config.strings.noThreads) +
      '</div>';

  refs.panel.innerHTML = [
    '<div class="ra-visual-feedback-panel__header">',
    '<div class="ra-visual-feedback-panel__header-row">',
    '<div>',
    '<h2 class="ra-visual-feedback-panel__title">',
    escapeHtml(config.strings.threads),
    '</h2>',
    '<div class="ra-visual-feedback-panel__subtitle">',
    escapeHtml(config.pageUrl || ''),
    '</div>',
    '</div>',
    iconButtonMarkup('toggle-panel', config.strings.close, 'dismiss'),
    '</div>',
    '</div>',
    '<div class="ra-visual-feedback-panel__body">',
    body,
    '</div>',
  ].join('');
}

function renderThreadPanel(config: WidgetConfig, state: WidgetState, refs: WidgetRefs): void {
  if (!refs.panel) return;

  const thread = getActiveThread(state);
  if (!thread) return;

  const replyTarget = state.replyParentId
    ? findReplyById(thread.replies, state.replyParentId)
    : null;
  const replyTargetMarkup = replyTarget
    ? [
        '<div class="ra-visual-feedback-help">',
        escapeHtml(config.strings.replyingTo),
        ': ',
        escapeHtml(replyTarget.author.name || config.strings.guest),
        ' ',
        actionButtonMarkup(
          'ra-visual-feedback-inline-button',
          'clear-reply-target',
          config.strings.cancel,
          'dismiss',
          {},
          { iconOnly: true }
        ),
        '</div>',
      ].join('')
    : '';

  refs.panel.innerHTML = [
    '<div class="ra-visual-feedback-panel__header">',
    '<div class="ra-visual-feedback-panel__header-row">',
    '<div>',
    '<h2 class="ra-visual-feedback-panel__title">',
    escapeHtml(config.strings.threads),
    '</h2>',
    '<div class="ra-visual-feedback-panel__subtitle">',
    escapeHtml(thread.selector),
    '</div>',
    '</div>',
    '<div class="ra-visual-feedback-panel__actions">',
    actionButtonMarkup(
      'ra-visual-feedback-inline-button',
      'back-to-list',
      config.strings.backToThreads,
      'arrow-left-alt2',
      {},
      { iconOnly: true }
    ),
    iconButtonMarkup('toggle-panel', config.strings.close, 'dismiss'),
    '</div>',
    '</div>',
    '</div>',
    '<div class="ra-visual-feedback-panel__body">',
    renderThreadDetail(config, thread, state),
    replyTargetMarkup,
    renderReplyForm(config, state, thread),
    '</div>',
  ].join('');

  initializeRichTextEditors(refs);
}

function renderListPagination(config: WidgetConfig, state: WidgetState, totalPages: number): string {
  if (totalPages <= 1) {
    return '';
  }

  const pageOfText = (config.strings.pageOf || 'Page %1$s of %2$s')
    .replace('%1$s', String(state.listPage))
    .replace('%2$s', String(totalPages));

  return [
    '<div class="ra-visual-feedback-pagination">',
    '<button type="button" class="ra-visual-feedback-pagination-button" data-action="threads-prev-page"',
    state.listPage <= 1 ? ' disabled' : '',
    '>',
    escapeHtml(config.strings.previousPage),
    '</button>',
    '<span class="ra-visual-feedback-pagination-status">',
    escapeHtml(pageOfText),
    '</span>',
    '<button type="button" class="ra-visual-feedback-pagination-button" data-action="threads-next-page"',
    state.listPage >= totalPages ? ' disabled' : '',
    '>',
    escapeHtml(config.strings.nextPage),
    '</button>',
    '</div>',
  ].join('');
}

function renderPriorityBadge(config: WidgetConfig, thread: Thread): string {
  if (thread.priority === 'high') {
    return (
      '<span class="ra-visual-feedback-priority ra-visual-feedback-priority--high">' +
      escapeHtml(config.strings.priorityHigh) +
      '</span>'
    );
  }
  if (thread.priority === 'important') {
    return (
      '<span class="ra-visual-feedback-priority ra-visual-feedback-priority--important">' +
      escapeHtml(config.strings.priorityImportant) +
      '</span>'
    );
  }
  return '';
}

function renderPriorityButtons(config: WidgetConfig, thread: Thread): string {
  const current = thread.priority || 'normal';
  const options: Array<[string, string]> = [
    ['normal', config.strings.priorityNormal],
    ['important', config.strings.priorityImportant],
    ['high', config.strings.priorityHigh],
  ];
  let markup = '<div class="ra-visual-feedback-priority-actions">';
  options.forEach(([value, label]) => {
    const isActive = current === value;
    markup +=
      '<button type="button" class="ra-visual-feedback-priority-button' +
      (isActive ? ' is-active' : '') +
      '" data-action="set-thread-priority" data-thread-id="' +
      String(thread.id) +
      '" data-priority="' +
      escapeHtml(value) +
      '" aria-pressed="' +
      String(isActive) +
      '">' +
      escapeHtml(label) +
      '</button>';
  });
  markup += '</div>';
  return markup;
}

function renderThreadCard(config: WidgetConfig, thread: Thread, index: number): string {
  const excerpt = getCommentExcerpt(thread.content, thread.contentIsHtml);
  const replyCount = countReplies(thread.replies);
  const markerIndex =
    typeof index === 'number'
      ? index + 1
      : getVisibleThreads({ threads: [thread] } as any).indexOf(thread) + 1;

  return [
    '<button type="button" class="ra-visual-feedback-thread-card" data-action="open-thread" data-thread-id="',
    String(thread.id),
    '">',
    '<div class="ra-visual-feedback-thread-meta">',
    '<span class="ra-visual-feedback-status ra-visual-feedback-status--',
    escapeHtml(thread.status),
    '">',
    escapeHtml(
      thread.status === 'resolved'
        ? config.strings.resolved
        : config.strings.open
    ),
    '</span>',
    renderPriorityBadge(config, thread),
    renderDeviceBadge(thread),
    '<span class="ra-visual-feedback-meta-item">',
    iconMarkup('location', 'ra-visual-feedback-meta-icon'),
    '#',
    String(markerIndex),
    '</span>',
    '<span class="ra-visual-feedback-meta-item">',
    iconMarkup('admin-users', 'ra-visual-feedback-meta-icon'),
    escapeHtml(thread.author.name || config.strings.guest),
    '</span>',
    '<span class="ra-visual-feedback-meta-item">',
    iconMarkup('calendar-alt', 'ra-visual-feedback-meta-icon'),
    escapeHtml(formatDate(thread.createdAt)),
    '</span>',
    '<span class="ra-visual-feedback-meta-item">',
    iconMarkup('admin-comments', 'ra-visual-feedback-meta-icon'),
    String(replyCount),
    ' ',
    escapeHtml(config.strings.replies),
    '</span>',
    thread.attachmentUrl
      ? '<span class="ra-visual-feedback-meta-item">' +
        iconMarkup('paperclip', 'ra-visual-feedback-meta-icon') +
        '</span>'
      : '',
    '</div>',
    '<p class="ra-visual-feedback-thread-content">',
    escapeHtml(excerpt),
    '</p>',
    '<div class="ra-visual-feedback-thread-anchor">',
    escapeHtml(thread.selector),
    '</div>',
    '</button>',
  ].join('');
}

function renderThreadDetail(config: WidgetConfig, thread: Thread, state: WidgetState): string {
  return [
    '<div class="ra-visual-feedback-thread-detail">',
    '<div class="ra-visual-feedback-thread-meta">',
    '<span class="ra-visual-feedback-status ra-visual-feedback-status--',
    escapeHtml(thread.status),
    '">',
    escapeHtml(
      thread.status === 'resolved'
        ? config.strings.resolved
        : config.strings.open
    ),
    '</span>',
    renderPriorityBadge(config, thread),
    renderDeviceBadge(thread),
    '<span class="ra-visual-feedback-meta-item">',
    iconMarkup('admin-users', 'ra-visual-feedback-meta-icon'),
    escapeHtml(thread.author.name || config.strings.guest),
    '</span>',
    '<span class="ra-visual-feedback-meta-item">',
    iconMarkup('calendar-alt', 'ra-visual-feedback-meta-icon'),
    escapeHtml(formatDate(thread.createdAt)),
    '</span>',
    '</div>',
    state.editingThreadContent && thread.canEdit
      ? renderEditForm(config, state, 'edit-thread', thread.id, 0, thread.content, 'edit-thread')
      : renderCommentContentMarkup(
          thread.content,
          thread.contentIsHtml,
          'ra-visual-feedback-thread-content'
        ),
    renderAttachmentMarkup(thread.attachmentUrl || '', thread.attachmentId, config.strings),
    renderScreenshotMarkup(thread.screenshotUri || ''),
    '<div class="ra-visual-feedback-thread-anchor">',
    escapeHtml(thread.selector),
    '</div>',
    '<div class="ra-visual-feedback-thread-actions">',
    thread.canResolve && thread.status !== 'resolved'
      ? actionButtonMarkup(
          'ra-visual-feedback-resolve-button',
          'resolve-thread',
          config.strings.resolve,
          'yes-alt',
          { threadId: thread.id },
          { iconOnly: true }
        )
      : '',
    thread.canEdit
      ? actionButtonMarkup(
          'ra-visual-feedback-resolve-button',
          'edit-thread',
          config.strings.edit,
          'edit',
          { threadId: thread.id },
          { iconOnly: true }
        )
      : '',
    thread.canDelete
      ? actionButtonMarkup(
          'ra-visual-feedback-resolve-button',
          'delete-thread',
          config.strings.delete,
          'trash',
          { threadId: thread.id },
          { iconOnly: true }
        )
      : '',
    thread.canEdit ? renderPriorityButtons(config, thread) : '',
    '</div>',
    '</div>',
    '<div class="ra-visual-feedback-replies">',
    thread.replies.length ? renderReplies(config, thread.replies, state) : '',
    '</div>',
  ].join('');
}

function renderReplies(config: WidgetConfig, replies: Reply[], state: WidgetState): string {
  return replies
    .map(function (reply) {
      return [
        '<div class="ra-visual-feedback-reply-card">',
        '<div class="ra-visual-feedback-reply-meta">',
        '<span class="ra-visual-feedback-meta-item">',
        iconMarkup('admin-users', 'ra-visual-feedback-meta-icon'),
        escapeHtml(reply.author.name || config.strings.guest),
        '</span>',
        '<span class="ra-visual-feedback-meta-item">',
        iconMarkup('calendar-alt', 'ra-visual-feedback-meta-icon'),
        escapeHtml(formatDate(reply.createdAt)),
        '</span>',
        '</div>',
        state.editingReplyId === reply.id && reply.canEdit
          ? renderEditForm(
              config,
              state,
              'edit-reply',
              state.activeThreadId,
              reply.id,
              reply.content,
              'edit-reply-' + reply.id
            )
          : renderCommentContentMarkup(
              reply.content,
              reply.contentIsHtml,
              'ra-visual-feedback-reply-content'
            ),
        renderAttachmentMarkup(reply.attachmentUrl || '', reply.attachmentId, config.strings),
        renderScreenshotMarkup(reply.screenshotUri || ''),
        '<div class="ra-visual-feedback-reply-actions">',
        actionButtonMarkup(
          'ra-visual-feedback-inline-button',
          'reply-to-reply',
          config.strings.replyToThis,
          'undo',
          { replyId: reply.id },
          { iconOnly: true }
        ),
        reply.canEdit
          ? actionButtonMarkup(
              'ra-visual-feedback-inline-button',
              'edit-reply',
              config.strings.edit,
              'edit',
              { threadId: state.activeThreadId, replyId: reply.id },
              { iconOnly: true }
            )
          : '',
        reply.canDelete
          ? actionButtonMarkup(
              'ra-visual-feedback-inline-button',
              'delete-reply',
              config.strings.delete,
              'trash',
              { threadId: state.activeThreadId, replyId: reply.id },
              { iconOnly: true }
            )
          : '',
        '</div>',
        reply.children && reply.children.length
          ? '<div class="ra-visual-feedback-reply-children">' +
            renderReplies(config, reply.children, state) +
            '</div>'
          : '',
        '</div>',
      ].join('');
    })
    .join('');
}

function renderEditForm(
  config: WidgetConfig,
  state: WidgetState,
  formName: string,
  threadId: number,
  replyId: number,
  initialContent: string,
  editorId: string
): string {
  return [
    '<form class="ra-visual-feedback-form" data-form="',
    escapeAttribute(formName),
    '" data-thread-id="',
    escapeAttribute(String(threadId)),
    '" data-reply-id="',
    escapeAttribute(String(replyId)),
    '">',
    renderContentField(editorId, config.strings.editComment, config.strings.editComment, initialContent, config.strings),
    '<div class="ra-visual-feedback-form__actions">',
    '<button type="submit" class="ra-visual-feedback-submit">',
    contentWithIcon(state.busy ? config.strings.saving : config.strings.saveChanges, 'yes'),
    '</button>',
    actionButtonMarkup(
      'ra-visual-feedback-inline-button',
      'cancel-edit',
      config.strings.cancel,
      'dismiss',
      {},
      { iconOnly: true }
    ),
    '</div>',
    '</form>',
  ].join('');
}

function renderReplyForm(config: WidgetConfig, state: WidgetState, thread: Thread): string {
  if (!config.permissions.canComment) {
    return (
      '<div class="ra-visual-feedback-help">' +
      escapeHtml(config.strings.loginRequired) +
      '</div>'
    );
  }

  if (thread.status === 'resolved') {
    return (
      '<div class="ra-visual-feedback-help">' +
      escapeHtml(config.strings.resolvedSaved) +
      '</div>'
    );
  }

  return [
    '<form class="ra-visual-feedback-form" data-form="reply">',
    renderGuestFields(config, state),
    renderContentField(
      'reply',
      config.strings.writeReply,
      config.strings.writeReply,
      '',
      config.strings
    ),
    renderAttachmentField(config, state, 'reply-attachment'),
    '<div class="ra-visual-feedback-form__actions">',
    '<button type="submit" class="ra-visual-feedback-submit">',
    contentWithIcon(
      state.busy ? config.strings.saving : config.strings.postReply,
      state.busy ? 'update' : 'undo'
    ),
    '</button>',
    '</div>',
    '</form>',
  ].join('');
}

export function renderContentField(
  editorId: string,
  label: string,
  placeholder: string,
  initialValue: string = '',
  strings?: Record<string, string>
): string {
  const labelId = 'ra-visual-feedback-editor-label-' + editorId;
  const toolbarId = 'ra-visual-feedback-editor-toolbar-' + editorId;

  return [
    '<div class="ra-visual-feedback-field">',
    '<div class="ra-visual-feedback-field__label" id="',
    escapeAttribute(labelId),
    '">',
    escapeHtml(label),
    '</div>',
    '<div class="ra-visual-feedback-rich-text-shell">',
    renderRichTextToolbar(toolbarId, strings),
    '<div class="ra-visual-feedback-rich-text" data-rich-text-editor="true" data-editor-id="',
    escapeAttribute(editorId),
    '" data-toolbar-id="',
    escapeAttribute(toolbarId),
    '" data-label-id="',
    escapeAttribute(labelId),
    '" data-placeholder="',
    escapeAttribute(placeholder),
    '" data-link-prompt-label="',
    escapeAttribute((strings && strings.formatLinkUrlPrompt) || 'Link URL'),
    '" data-link-invalid-message="',
    escapeAttribute(
      (strings && strings.formatLinkUrlInvalid) || 'Please enter a valid URL.'
    ),
    '" data-initial-content="',
    escapeAttribute(initialValue),
    '"></div>',
    '</div>',
    '<input type="hidden" name="content" value="',
    escapeAttribute(initialValue),
    '" />',
    '</div>',
  ].join('');
}

function renderRichTextToolbar(toolbarId: string, strings?: Record<string, string>): string {
  const s = strings || {};
  return [
    '<div class="ra-visual-feedback-rich-text-toolbar" id="',
    escapeAttribute(toolbarId),
    '" aria-label="',
    escapeAttribute(s.formattingToolbar || 'Formatting toolbar'),
    '">',
    '<span class="ra-visual-feedback-rich-text-toolbar__group">',
    '<button type="button" data-lexical-format="bold" aria-pressed="false" aria-label="',
    escapeAttribute(s.formatBold || 'Bold'),
    '" title="',
    escapeAttribute(s.formatBold || 'Bold'),
    '">',
    iconMarkup('format-bold'),
    '</button>',
    '<button type="button" data-lexical-format="italic" aria-pressed="false" aria-label="',
    escapeAttribute(s.formatItalic || 'Italic'),
    '" title="',
    escapeAttribute(s.formatItalic || 'Italic'),
    '">',
    iconMarkup('format-italic'),
    '</button>',
    '<button type="button" data-lexical-format="underline" aria-pressed="false" aria-label="',
    escapeAttribute(s.formatUnderline || 'Underline'),
    '" title="',
    escapeAttribute(s.formatUnderline || 'Underline'),
    '">',
    iconMarkup('format-underline'),
    '</button>',
    '<button type="button" data-lexical-format="strikethrough" aria-pressed="false" aria-label="',
    escapeAttribute(s.formatStrike || 'Strikethrough'),
    '" title="',
    escapeAttribute(s.formatStrike || 'Strikethrough'),
    '">',
    iconMarkup('format-strike'),
    '</button>',
    '</span>',
    '<span class="ra-visual-feedback-rich-text-toolbar__group">',
    '<button type="button" data-lexical-list="ordered" aria-pressed="false" aria-label="',
    escapeAttribute(s.formatOrderedList || 'Numbered list'),
    '" title="',
    escapeAttribute(s.formatOrderedList || 'Numbered list'),
    '">',
    iconMarkup('format-list-ordered'),
    '</button>',
    '<button type="button" data-lexical-list="bullet" aria-pressed="false" aria-label="',
    escapeAttribute(s.formatBulletList || 'Bullet list'),
    '" title="',
    escapeAttribute(s.formatBulletList || 'Bullet list'),
    '">',
    iconMarkup('format-list'),
    '</button>',
    '</span>',
    '<span class="ra-visual-feedback-rich-text-toolbar__group">',
    '<button type="button" data-lexical-block="quote" aria-pressed="false" aria-label="',
    escapeAttribute(s.formatQuote || 'Blockquote'),
    '" title="',
    escapeAttribute(s.formatQuote || 'Blockquote'),
    '">',
    iconMarkup('format-quote'),
    '</button>',
    '<button type="button" data-lexical-block="code" aria-pressed="false" aria-label="',
    escapeAttribute(s.formatCodeBlock || 'Code block'),
    '" title="',
    escapeAttribute(s.formatCodeBlock || 'Code block'),
    '">',
    iconMarkup('format-code'),
    '</button>',
    '<button type="button" data-lexical-link="true" aria-label="',
    escapeAttribute(s.formatLink || 'Insert link'),
    '" title="',
    escapeAttribute(s.formatLink || 'Insert link'),
    '">',
    iconMarkup('format-link'),
    '</button>',
    '<button type="button" data-lexical-action="clear" aria-label="',
    escapeAttribute(s.formatClear || 'Clear formatting'),
    '" title="',
    escapeAttribute(s.formatClear || 'Clear formatting'),
    '">',
    iconMarkup('format-clear'),
    '</button>',
    '</span>',
    '</div>',
  ].join('');
}

export function renderAttachmentField(
  config: WidgetConfig,
  state: WidgetState,
  fieldId: string
): string {
  const file = state.attachmentFile;
  const attached = state.pendingAttachment;
  const fileName = file ? file.name : '';
  const isAttached = attached && attached.attachmentUrl;
  const isUploading = state.uploadingAttachment;

  return [
    '<div class="ra-visual-feedback-attachment-field" data-attachment-field="',
    escapeAttribute(fieldId),
    '">',
    '<input type="file" id="ra-visual-feedback-file-',
    escapeAttribute(fieldId),
    '" class="ra-visual-feedback-file-input" ',
    'accept="' +
      (config.upload && config.upload.allowedTypes
        ? Object.keys(config.upload.allowedTypes)
            .map(function (ext) {
              return '.' + ext;
            })
            .join(',')
        : '') +
      '" ',
    isAttached || isUploading ? 'disabled' : '',
    '/>',
    '<label for="ra-visual-feedback-file-',
    escapeAttribute(fieldId),
    '" class="ra-visual-feedback-file-label',
    isUploading ? ' is-uploading' : '',
    '">',
    iconMarkup('paperclip', 'ra-visual-feedback-meta-icon'),
    '<span class="ra-visual-feedback-file-label__text">',
    isUploading
      ? escapeHtml(config.strings.uploading)
      : isAttached
      ? escapeHtml(config.strings.fileAttached)
      : escapeHtml(config.strings.attachFile),
    '</span>',
    isAttached || file
      ? '<span class="ra-visual-feedback-file-label__name">' +
        escapeHtml(
          fileName ||
            (attached ? attached.attachmentUrl.split('/').pop() : '')
        ) +
        '</span>'
      : '',
    isAttached
      ? '<button type="button" class="ra-visual-feedback-inline-button ra-visual-feedback-remove-file" data-action="remove-file">' +
        escapeHtml(config.strings.removeFile) +
        '</button>'
      : '',
    isUploading
      ? '<span class="ra-visual-feedback-upload-spinner" aria-hidden="true"></span>'
      : '',
    '</label>',
    '</div>',
  ].join('');
}

export function updateAttachmentField(
  config: WidgetConfig,
  state: WidgetState,
  container: HTMLElement | null
): void {
  if (!container) return;

  const fieldId = container.getAttribute('data-attachment-field');
  if (!fieldId) return;

  const replacement = document.createElement('div');
  replacement.innerHTML = renderAttachmentField(config, state, fieldId);

  if (replacement.firstChild) {
    container.parentNode?.replaceChild(replacement.firstChild, container);
  }
}

function renderGuestFields(config: WidgetConfig, state: WidgetState): string {
  if (config.currentUser && config.currentUser.isLoggedIn) {
    return '';
  }

  return [
    '<label>',
    escapeHtml(config.strings.guestName),
    '<input class="ra-visual-feedback-input" type="text" name="author_name" value="',
    escapeAttribute(state.guestName),
    '" required />',
    '</label>',
    '<label>',
    escapeHtml(config.strings.guestEmail),
    '<input class="ra-visual-feedback-input" type="email" name="author_email" value="',
    escapeAttribute(state.guestEmail),
    '" />',
    '</label>',
  ].join('');
}

export function renderMarkers(config: WidgetConfig, state: WidgetState, refs: WidgetRefs): void {
  if (!refs.markers) return;

  const threads = getVisibleThreads(state);
  refs.markers.innerHTML = threads
    .map(function (thread, index) {
      const position = getAnchorPosition(thread);
      if (!position) {
        return '';
      }

      let deviceClass = '';
      let deviceAttr = '';
      if (thread.deviceContext) {
        const deviceParts = thread.deviceContext.split(':');
        deviceClass =
          ' ra-visual-feedback-marker--' +
          escapeAttribute(deviceParts[0] || 'unknown');
        deviceAttr =
          ' data-device-context="' +
          escapeAttribute(thread.deviceContext) +
          '"';
      }
      const statusClass = thread.status === 'resolved' ? ' is-resolved' : '';
      return [
        '<button type="button" class="ra-visual-feedback-marker',
        statusClass,
        deviceClass,
        '" style="left:',
        String(position.left),
        'px;top:',
        String(position.top),
        'px;"',
        deviceAttr,
        ' data-action="open-thread" data-thread-id="',
        String(thread.id),
        '" aria-label="',
        escapeAttribute(config.strings.viewThread),
        '">',
        String(index + 1),
        '</button>',
      ].join('');
    })
    .join('');
}

export function renderPopoverContent(config: WidgetConfig, state: WidgetState, refs: WidgetRefs): void {
  if (!refs.popover) return;

  refs.popover.innerHTML = [
    '<div class="ra-visual-feedback-popover__header">',
    '<h2 class="ra-visual-feedback-popover__title">',
    escapeHtml(config.strings.newComment),
    '</h2>',
    iconButtonMarkup('cancel-compose', config.strings.close, 'dismiss'),
    '</div>',
    '<div class="ra-visual-feedback-composer-meta"><strong>',
    escapeHtml(config.strings.selectElement),
    ':</strong> ',
    escapeHtml(state.selectedAnchor?.selector || ''),
    '</div>',
    '<form class="ra-visual-feedback-form" data-form="thread">',
    renderGuestFields(config, state),
    renderContentField(
      'thread',
      config.strings.writeComment,
      config.strings.writeComment,
      '',
      config.strings
    ),
    renderAttachmentField(config, state, 'thread-attachment'),
    '<div class="ra-visual-feedback-form__actions">',
    '<button type="submit" class="ra-visual-feedback-submit">',
    contentWithIcon(
      state.busy ? config.strings.saving : config.strings.postComment,
      state.busy ? 'update' : 'admin-comments'
    ),
    '</button>',
    actionButtonMarkup(
      'ra-visual-feedback-ghost-button',
      'cancel-compose',
      config.strings.cancel,
      'dismiss',
      {},
      { iconOnly: true }
    ),
    '</div>',
    '</form>',
  ].join('');
}

export function getVisibleThreads(state: WidgetState): Thread[] {
  const deviceKey = getDeviceContextKey(state);
  return state.threads.filter(function (thread) {
    if (!state.showResolved && thread.status === 'resolved') {
      return false;
    }
    if (!state.deviceMode) {
      return !thread.deviceContext;
    }
    return thread.deviceContext === deviceKey;
  });
}

export function getThreadById(state: WidgetState, id: number): Thread | null {
  return (
    state.threads.find(function (thread) {
      return thread.id === id;
    }) || null
  );
}

export function getActiveThread(state: WidgetState): Thread | null {
  return getThreadById(state, state.activeThreadId);
}

export function findReplyById(replies: Reply[], id: number): Reply | null {
  for (let i = 0; i < replies.length; i++) {
    if (replies[i].id === id) {
      return replies[i];
    }
    if (replies[i].children && replies[i].children.length) {
      const nested = findReplyById(replies[i].children, id);
      if (nested) {
        return nested;
      }
    }
  }
  return null;
}

export function countReplies(replies: Reply[]): number {
  return replies.reduce(function (total, reply) {
    return total + 1 + countReplies(reply.children || []);
  }, 0);
}

function renderDeviceBadge(thread: Thread): string {
  if (!thread.deviceContext) {
    return '';
  }
  const label = getDeviceLabelFromContext(thread.deviceContext);
  const parts = thread.deviceContext.split(':');
  let icon = 'smartphone';
  if (parts[0] === 'wide-desktop' || parts[0] === 'large-desktop') {
    icon = 'desktop';
  } else if (parts[0] === 'tablet') {
    icon = 'tablet';
  }
  return [
    '<span class="ra-visual-feedback-device-badge">',
    iconMarkup(icon, 'ra-visual-feedback-meta-icon'),
    escapeHtml(label),
    '</span>',
  ].join('');
}

function getDeviceLabelFromContext(context: string): string {
  if (!context) {
    return '';
  }
  const parts = context.split(':');
  if (!parts[0]) {
    return '';
  }
  let label = parts[0].replace(/-/g, ' ');
  label = label.replace(/\b\w/g, function (c) {
    return c.toUpperCase();
  });
  const width = parts[1];
  if (width) {
    label += ' ' + width;
  }
  return label;
}

export function getDeviceContextKey(state: WidgetState): string {
  if (!state.deviceMode) {
    return '';
  }
  let key = state.deviceMode.preset.name
    .toLowerCase()
    .replace(/\s+/g, '-');
  if (state.deviceMode.preset.isCustom) {
    key = 'custom';
  }
  return key + ':' + String(state.deviceMode.preset.width);
}

export function getAnchorPosition(thread: Thread): { left: number; top: number } | null {
  let element: Element | null = null;
  if (thread.selector) {
    try {
      element = document.querySelector(thread.selector);
    } catch {
      element = null;
    }
  }

  if (element) {
    const rect = element.getBoundingClientRect();
    const left =
      window.scrollX + rect.left + rect.width * (thread.offsetX || 0);
    const top = window.scrollY + rect.top + rect.height * (thread.offsetY || 0);
    return { left: Math.round(left * 100) / 100, top: Math.round(top * 100) / 100 };
  }

  if (
    typeof thread.anchorX === 'number' &&
    typeof thread.anchorY === 'number'
  ) {
    return { left: thread.anchorX, top: thread.anchorY };
  }

  return null;
}

export function getDevicePresets(): DevicePreset[] {
  return devicePresets;
}

import {
  ArrowLeft,
  Bold,
  CalendarDays,
  CircleCheck,
  Code,
  CornerUpLeft,
  Eye,
  EyeOff,
  FileText,
  Italic,
  Link2,
  List,
  ListOrdered,
  LoaderCircle,
  MapPin,
  Maximize2,
  MessageSquare,
  MessagesSquare,
  Monitor,
  MousePointer2,
  Paperclip,
  Quote,
  RemoveFormatting,
  Smartphone,
  Strikethrough,
  Tablet,
  Underline,
  UserRound,
  X,
} from '@lucide/icons';
import { buildLucideSvg } from '@lucide/icons/build';
import type { LucideIconData } from '@lucide/icons';

const iconSet: Record<string, LucideIconData> = {
  'admin-comments': MessagesSquare,
  'admin-site-alt3': MousePointer2,
  'admin-users': UserRound,
  'arrow-left-alt2': ArrowLeft,
  'calendar-alt': CalendarDays,
  desktop: Monitor,
  dismiss: X,
  'editor-expand': Maximize2,
  'format-chat': MessageSquare,
  'format-bold': Bold,
  'format-clear': RemoveFormatting,
  'format-code': Code,
  'format-italic': Italic,
  'format-link': Link2,
  'format-list': List,
  'format-list-ordered': ListOrdered,
  'format-quote': Quote,
  'format-strike': Strikethrough,
  'format-underline': Underline,
  hidden: EyeOff,
  location: MapPin,
  'media-document': FileText,
  paperclip: Paperclip,
  smartphone: Smartphone,
  tablet: Tablet,
  undo: CornerUpLeft,
  update: LoaderCircle,
  visibility: Eye,
  'yes-alt': CircleCheck,
};

export function cssEscape(value: string): string {
  if (window.CSS && window.CSS.escape) {
    return window.CSS.escape(value);
  }
  return value.replace(/([^a-zA-Z0-9_-])/g, '\\$1');
}

export function roundNumber(number: number, decimals: number): number {
  const factor = Math.pow(10, decimals);
  return Math.round(number * factor) / factor;
}

export function escapeHtml(value: string | number | null | undefined): string {
  return String(value || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

export function escapeAttribute(value: string | number | null | undefined): string {
  return escapeHtml(value);
}

export function iconMarkup(name: string, extraClass?: string): string {
  const icon = iconSet[name] || MessageSquare;
  const classes = [
    'ra-visual-feedback-icon',
    extraClass || '',
    name === 'update' ? 'ra-visual-feedback-icon--spin' : '',
  ]
    .filter(Boolean)
    .join(' ');

  return buildLucideSvg(icon, {
    size: 16,
    strokeWidth: 1.75,
    className: escapeAttribute(classes),
  });
}

export function contentWithIcon(label: string, icon: string, iconOnly?: boolean): string {
  return (
    iconMarkup(icon, 'ra-visual-feedback-button__icon') +
    '<span class="ra-visual-feedback-button__label' +
    (iconOnly ? ' ra-visual-feedback-button__label--sr' : '') +
    '">' +
    escapeHtml(label) +
    '</span>'
  );
}

export function buildDataAttributes(action: string, data: Record<string, any>): string {
  let attrs = ' data-action="' + escapeAttribute(action) + '"';
  Object.keys(data || {}).forEach(function (key) {
    attrs +=
      ' data-' +
      key.replace(/[A-Z]/g, function (char) {
        return '-' + char.toLowerCase();
      }) +
      '="' +
      escapeAttribute(data[key]) +
      '"';
  });
  return attrs;
}

export function actionButtonMarkup(
  className: string,
  action: string,
  label: string,
  icon: string,
  data: Record<string, any>,
  options?: {
    active?: boolean;
    iconOnly?: boolean;
    extraClass?: string;
    pressed?: boolean;
    expanded?: boolean;
    count?: number;
  }
): string {
  options = options || {};
  let classes = className;
  let attributeMarkup = '';

  if (options.active) {
    classes += ' is-active';
  }
  if (options.iconOnly) {
    classes += ' ' + className + '--icon-only ra-visual-feedback-has-tooltip';
  }
  if (options.extraClass) {
    classes += ' ' + options.extraClass;
  }
  if (typeof options.pressed === 'boolean') {
    attributeMarkup += ' aria-pressed="' + (options.pressed ? 'true' : 'false') + '"';
  }
  if (typeof options.expanded === 'boolean') {
    attributeMarkup += ' aria-expanded="' + (options.expanded ? 'true' : 'false') + '"';
  }

  return (
    '<button type="button" class="' +
    classes +
    '"' +
    buildDataAttributes(action, data || {}) +
    ' aria-label="' +
    escapeAttribute(label) +
    '"' +
    attributeMarkup +
    (options.iconOnly ? ' data-tooltip="' + escapeAttribute(label) + '"' : '') +
    '>' +
    (icon ? contentWithIcon(label, icon, !!options.iconOnly) : escapeHtml(label)) +
    (typeof options.count !== 'undefined'
      ? '<span class="ra-visual-feedback-toolbar__count">' + String(options.count) + '</span>'
      : '') +
    '</button>'
  );
}

export function iconButtonMarkup(action: string, label: string, icon: string): string {
  return actionButtonMarkup('ra-visual-feedback-icon-button', action, label, icon, {}, { iconOnly: true });
}

export function buttonMarkup(
  label: string,
  action: string,
  active: boolean,
  data: Record<string, any>,
  icon: string,
  options?: {
    iconOnly?: boolean;
    extraClass?: string;
    count?: number;
    expanded?: boolean;
  }
): string {
  options = options || {};
  return actionButtonMarkup('ra-visual-feedback-button', action, label, icon, data, {
    ...options,
    active,
    pressed: active,
  });
}

export function formatDate(value: string): string {
  try {
    return new Intl.DateTimeFormat(undefined, {
      dateStyle: 'medium',
      timeStyle: 'short',
    }).format(new Date(value));
  } catch {
    return value;
  }
}

export function getCommentPlainText(content: string, contentIsHtml?: boolean): string {
  if (!content) {
    return '';
  }

  if (!contentIsHtml) {
    return String(content)
      .replace(/\u00a0/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();
  }

  const temporaryContainer = document.createElement('div');
  temporaryContainer.innerHTML = String(content);

  return String(
    temporaryContainer.textContent || temporaryContainer.innerText || '',
  )
    .replace(/\u00a0/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

export function getCommentExcerpt(content: string, contentIsHtml?: boolean): string {
  const text = getCommentPlainText(content, contentIsHtml);
  return text.length > 120 ? text.slice(0, 117) + '\u2026' : text;
}

export function renderCommentContentMarkup(
  content: string,
  contentIsHtml: boolean | undefined,
  className: string
): string {
  const html = contentIsHtml
    ? String(content || '')
    : escapeHtml(content).replace(/\n/g, '<br>');

  return '<div class="' + escapeAttribute(className) + '">' + html + '</div>';
}

export function renderAttachmentMarkup(attachmentUrl: string, attachmentId?: number, strings?: Record<string, string>): string {
  if (!attachmentUrl) {
    return '';
  }

  const isImage = /\.(jpg|jpeg|png|gif|webp|svg)(\?|$)/i.test(attachmentUrl);
  const label = isImage
    ? (strings?.viewAttachment || 'View attachment')
    : (strings?.downloadAttachment || 'Download attachment');
  const className = 'ra-visual-feedback-attachment';

  if (isImage) {
    return [
      '<div class="', className, ' ', className, '--image">',
      '<a href="', escapeAttribute(attachmentUrl), '" target="_blank" rel="noopener noreferrer">',
      '<img src="', escapeAttribute(attachmentUrl), '" alt="', escapeAttribute(label), '" loading="lazy" />',
      '</a>',
      '</div>',
    ].join('');
  }

  return [
    '<div class="', className, ' ', className, '--file">',
    iconMarkup('media-document', 'ra-visual-feedback-meta-icon'),
    '<a href="', escapeAttribute(attachmentUrl), '" target="_blank" rel="noopener noreferrer">',
    escapeHtml(label),
    '</a>',
    '</div>',
  ].join('');
}

export function renderScreenshotMarkup(uri: string): string {
  if (!uri) {
    return '';
  }

  return [
    '<div class="ra-visual-feedback-screenshot-display">',
    '<a href="', escapeAttribute(uri), '" target="_blank" rel="noopener noreferrer">',
    '<img src="', escapeAttribute(uri), '" alt="Screenshot" class="ra-visual-feedback-screenshot-image" />',
    '</a>',
    '</div>',
  ].join('');
}

import type { LexicalEditorWithDispose } from '@lexical/extension';

export type TextFormat = 'bold' | 'italic' | 'underline' | 'strikethrough';

export type BlockType = 'quote' | 'code';

export interface RichTextHandle {
  editor: LexicalEditorWithDispose;
  dispose(): void;
  getHtml(): string;
  getText(): string;
  setHtml(html: string): void;
  dispatchFormat(format: TextFormat): void;
  toggleList(ordered: boolean): void;
  toggleBlock(block: BlockType): void;
  toggleLink(url: string | null): void;
  clearFormatting(): void;
}

export interface WidgetConfig {
  restUrl: string;
  nonce: string;
  actionNonce?: string;
  pageUrl?: string;
  defaultTheme?: 'light' | 'dark' | 'system';
  currentUser: {
    isLoggedIn: boolean;
    displayName?: string;
  };
  permissions: {
    canView: boolean;
    canComment: boolean;
  };
  upload?: {
    maxSize?: number;
    allowedTypes?: Record<string, string>;
  };
  strings: Record<string, string>;
}

export interface DevicePreset {
  name: string;
  width: number;
  icon: string;
  isCustom?: boolean;
}

export interface DeviceMode {
  preset: DevicePreset;
}

export interface ThreadAuthor {
  name: string;
  email?: string;
}

export interface Thread {
  id: number;
  status: 'open' | 'resolved';
  priority?: 'normal' | 'important' | 'high';
  content: string;
  contentIsHtml?: boolean;
  selector: string;
  anchorX?: number;
  anchorY?: number;
  offsetX?: number;
  offsetY?: number;
  author: ThreadAuthor;
  createdAt: string;
  replies: Reply[];
  attachmentUrl?: string;
  attachmentId?: number;
  screenshotUri?: string;
  deviceContext?: string;
  canResolve?: boolean;
  canEdit?: boolean;
  canDelete?: boolean;
}

export interface Reply {
  id: number;
  feedbackId?: number;
  parentId?: number;
  canEdit?: boolean;
  canDelete?: boolean;
  content: string;
  contentIsHtml?: boolean;
  author: ThreadAuthor;
  createdAt: string;
  children: Reply[];
  attachmentUrl?: string;
  attachmentId?: number;
  screenshotUri?: string;
}

export interface AnchorData {
  selector: string;
  anchorX: number;
  anchorY: number;
  offsetX: number;
  offsetY: number;
}

export interface AttachmentData {
  attachmentUrl: string;
  attachmentId: number;
}

export interface EditorPayload {
  html: string;
  text: string;
}

export interface WidgetState {
  mode: 'navigate' | 'comment';
  threads: Thread[];
  panelOpen: boolean;
  panelView: 'list' | 'thread';
  activeThreadId: number;
  showResolved: boolean;
  deviceMode: DeviceMode | null;
  hoveredElement: Element | null;
  selectedAnchor: AnchorData | null;
  guestName: string;
  guestEmail: string;
  replyParentId: number;
  editingThreadContent: boolean;
  editingReplyId: number;
  listPage: number;
  attachmentFile: File | null;
  pendingAttachment: AttachmentData | null;
  uploadingAttachment: boolean;
  screenshotUri: string | null;
  capturingScreenshot: boolean;
  busy: boolean;
  notice: { message: string; isError: boolean } | null;
  popoverOpen: boolean;
}

export interface WidgetRefs {
  toolbar: HTMLElement | null;
  notice: HTMLElement | null;
  highlight: HTMLElement | null;
  markers: HTMLElement | null;
  popover: HTMLElement | null;
  panel: HTMLElement | null;
  richTextEditors: Record<string, RichTextHandle>;
}

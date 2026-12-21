import type { WidgetConfig, WidgetState, WidgetRefs } from './types';

export function createInitialState(config: WidgetConfig): WidgetState {
  return {
    mode: 'navigate',
    threads: [],
    panelOpen: false,
    panelView: 'list',
    activeThreadId: 0,
    showResolved: false,
    deviceMode: null,
    hoveredElement: null,
    selectedAnchor: null,
    guestName:
      config.currentUser && config.currentUser.displayName
        ? config.currentUser.displayName
        : '',
    guestEmail: '',
    replyParentId: 0,
    editingThreadContent: false,
    editingReplyId: 0,
    listPage: 1,
    attachmentFile: null,
    pendingAttachment: null,
    uploadingAttachment: false,
    screenshotUri: null,
    capturingScreenshot: false,
    busy: false,
    notice: null,
    popoverOpen: false,
  };
}

export function createInitialRefs(): WidgetRefs {
  return {
    toolbar: null,
    notice: null,
    highlight: null,
    markers: null,
    popover: null,
    panel: null,
    richTextEditors: {},
  };
}

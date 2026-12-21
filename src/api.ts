import type { WidgetConfig, Thread } from './types';

export function apiRequest(
  config: WidgetConfig,
  path: string,
  options?: {
    method?: string;
    headers?: Record<string, string>;
    body?: any;
  }
): Promise<any> {
  options = options || {};
  const requestOptions: RequestInit = {
    method: options.method || 'GET',
    headers: options.headers || {},
    credentials: 'same-origin',
  };

  (requestOptions.headers as Record<string, string>)['X-WP-Nonce'] = config.nonce;
  (requestOptions.headers as Record<string, string>)['X-RA-Visual-Feedback-Widget-Nonce'] =
    config.actionNonce || config.nonce;
  (requestOptions.headers as Record<string, string>).Accept = 'application/json';

  if (options.body) {
    if (options.body instanceof FormData) {
      requestOptions.body = options.body;
    } else {
      (requestOptions.headers as Record<string, string>)['Content-Type'] = 'application/json';
      requestOptions.body = options.body;
    }
  }

  return window
    .fetch(config.restUrl + path, requestOptions)
    .then(function (response) {
      return response
        .json()
        .catch(function () {
          return {};
        })
        .then(function (data) {
          if (!response.ok) {
            throw new Error(data.message || config.strings.networkError);
          }
          return data;
        });
    });
}

export function loadThreads(config: WidgetConfig): Promise<Thread[]> {
  return apiRequest(
    config,
    'threads?url=' + encodeURIComponent(config.pageUrl || window.location.href)
  ).then(function (threads) {
    return Array.isArray(threads) ? threads : [];
  });
}

export function uploadFile(config: WidgetConfig, file: File): Promise<any> {
  const body = new FormData();
  body.append('file', file);

  return apiRequest(config, 'upload', {
    method: 'POST',
    body: body,
  });
}

export function createThreadRequest(
  config: WidgetConfig,
  data: {
    selector: string;
    anchorX: number;
    anchorY: number;
    offsetX: number;
    offsetY: number;
    content: string;
    authorName: string;
    authorEmail: string;
    attachmentUrl: string;
    attachmentId: number;
    screenshotUri: string;
    deviceContext: string;
  }
): Promise<Thread> {
  return apiRequest(config, 'threads', {
    method: 'POST',
    body: JSON.stringify({
      page_url: config.pageUrl || window.location.href,
      page_title: document.title || '',
      selector: data.selector,
      anchor_x: data.anchorX,
      anchor_y: data.anchorY,
      offset_x: data.offsetX,
      offset_y: data.offsetY,
      content: data.content,
      author_name: data.authorName,
      author_email: data.authorEmail,
      attachment_url: data.attachmentUrl,
      attachment_id: data.attachmentId,
      screenshot_uri: data.screenshotUri,
      device_context: data.deviceContext,
    }),
  });
}

export function createReplyRequest(
  config: WidgetConfig,
  threadId: number,
  data: {
    content: string;
    parentReplyId: number;
    authorName: string;
    authorEmail: string;
    attachmentUrl: string;
    attachmentId: number;
    screenshotUri: string;
  }
): Promise<Thread> {
  return apiRequest(config, 'threads/' + threadId + '/replies', {
    method: 'POST',
    body: JSON.stringify({
      content: data.content,
      parent_reply_id: data.parentReplyId,
      author_name: data.authorName,
      author_email: data.authorEmail,
      attachment_url: data.attachmentUrl,
      attachment_id: data.attachmentId,
      screenshot_uri: data.screenshotUri,
    }),
  });
}

export function resolveThreadRequest(config: WidgetConfig, threadId: number): Promise<Thread> {
  return apiRequest(config, 'threads/' + threadId + '/resolve', {
    method: 'POST',
    body: JSON.stringify({}),
  });
}

export function updateThreadRequest(
  config: WidgetConfig,
  threadId: number,
  content?: string,
  priority?: Thread['priority']
): Promise<Thread> {
  const body: { content?: string; priority?: string } = {};
  if (typeof content === 'string') {
    body.content = content;
  }
  if (typeof priority === 'string') {
    body.priority = priority;
  }
  return apiRequest(config, 'threads/' + threadId, {
    method: 'PATCH',
    body: JSON.stringify(body),
  });
}

export function deleteThreadRequest(
  config: WidgetConfig,
  threadId: number
): Promise<{ id: number; deleted: boolean }> {
  return apiRequest(config, 'threads/' + threadId, {
    method: 'DELETE',
  });
}

export function updateReplyRequest(
  config: WidgetConfig,
  threadId: number,
  replyId: number,
  content: string
): Promise<Thread> {
  return apiRequest(config, 'threads/' + threadId + '/replies/' + replyId, {
    method: 'PATCH',
    body: JSON.stringify({ content: content }),
  });
}

export function deleteReplyRequest(
  config: WidgetConfig,
  threadId: number,
  replyId: number
): Promise<Thread> {
  return apiRequest(config, 'threads/' + threadId + '/replies/' + replyId, {
    method: 'DELETE',
  });
}

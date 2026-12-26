(function () {
  'use strict';

  if (typeof raVisualFeedbackWidgetClickUpData === 'undefined') {
    return;
  }

  var s = raVisualFeedbackWidgetClickUpData.strings;
  var restUrl = raVisualFeedbackWidgetClickUpData.restUrl;
  var nonce = raVisualFeedbackWidgetClickUpData.nonce;

  var token = '';
  var workspaceId = '';
  var workspaceName = '';
  var spaceId = '';
  var spaceName = '';
  var folderId = '';
  var folderName = '';
  var listId = '';
  var listName = '';

  var currentStep = 0;
  var totalSteps = 5;

  var overlay, wizard, steps, body, footer, closeBtn;

  function createWizard() {
    overlay = document.createElement('div');
    overlay.id = 'cm-clickup-wizard-overlay';

    wizard = document.createElement('div');
    wizard.id = 'cm-clickup-wizard';

    var header = document.createElement('div');
    header.id = 'cm-clickup-wizard-header';

    var title = document.createElement('h2');
    title.textContent = s.wizardTitle;

    closeBtn = document.createElement('button');
    closeBtn.id = 'cm-clickup-wizard-close';
    closeBtn.textContent = '×';
    closeBtn.addEventListener('click', destroyWizard);

    header.appendChild(title);
    header.appendChild(closeBtn);

    steps = document.createElement('div');
    steps.id = 'cm-clickup-wizard-steps';
    for (var i = 1; i <= totalSteps; i++) {
      var dot = document.createElement('div');
      dot.className = 'cm-clickup-step-indicator';
      dot.dataset.step = i;
      steps.appendChild(dot);
    }

    body = document.createElement('div');
    body.id = 'cm-clickup-wizard-body';

    footer = document.createElement('div');
    footer.id = 'cm-clickup-wizard-footer';

    wizard.appendChild(header);
    wizard.appendChild(steps);
    wizard.appendChild(body);
    wizard.appendChild(footer);
    overlay.appendChild(wizard);
    document.body.appendChild(overlay);

    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) {
        destroyWizard();
      }
    });

    document.addEventListener('keydown', onKeyDown);
  }

  function destroyWizard() {
    if (overlay && overlay.parentNode) {
      overlay.parentNode.removeChild(overlay);
    }
    document.removeEventListener('keydown', onKeyDown);
    overlay = wizard = steps = body = footer = closeBtn = null;
  }

  function onKeyDown(e) {
    if (e.key === 'Escape') {
      destroyWizard();
    }
  }

  function renderStep(stepIndex) {
    currentStep = stepIndex;

    var indicators = steps.querySelectorAll('.cm-clickup-step-indicator');
    indicators.forEach(function (dot, idx) {
      dot.className = 'cm-clickup-step-indicator';
      if (idx < currentStep) {
        dot.classList.add('is-done');
      } else if (idx === currentStep) {
        dot.classList.add('is-active');
      }
    });

    body.innerHTML = '';

    var btns = [];

    switch (stepIndex) {
      case 0:
        renderTokenStep();
        btns = [{ text: s.cancel, primary: false, action: destroyWizard }, { text: s.validate, primary: true, action: validateToken }];
        break;
      case 1:
        renderWorkspacesStep();
        btns = [{ text: s.cancel, primary: false, action: destroyWizard }];
        break;
      case 2:
        renderSpacesStep();
        btns = [{ text: s.back, primary: false, action: function () { renderStep(1); } }, { text: s.cancel, primary: false, action: destroyWizard }];
        break;
      case 3:
        renderFoldersStep();
        btns = [{ text: s.back, primary: false, action: function () { renderStep(2); } }, { text: s.cancel, primary: false, action: destroyWizard }];
        break;
      case 4:
        renderListsStep();
        btns = [{ text: s.back, primary: false, action: function () { renderStep(3); } }, { text: s.save, primary: true, action: saveConnection }];
        break;
    }

    footer.innerHTML = '';
    btns.forEach(function (btn) {
      var el = document.createElement('button');
      el.textContent = btn.text;
      el.className = btn.primary ? 'button button-primary' : 'button button-secondary';
      el.addEventListener('click', function (e) {
        e.preventDefault();
        btn.action();
      });
      footer.appendChild(el);
    });
  }

  function renderTokenStep() {
    var div = document.createElement('div');
    div.className = 'cm-clickup-wizard-step is-active';

    var h3 = document.createElement('h3');
    h3.textContent = s.step1Title;
    div.appendChild(h3);

    var label = document.createElement('label');
    label.setAttribute('for', 'cm-clickup-token-input');
    label.textContent = s.tokenLabel;
    div.appendChild(label);

    var input = document.createElement('input');
    input.type = 'password';
    input.id = 'cm-clickup-token-input';
    input.placeholder = s.tokenPlaceholder;
    input.value = token;
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        validateToken();
      }
    });
    div.appendChild(input);

    body.appendChild(div);
    input.focus();
  }

  function renderWorkspacesStep() {
    setBodyLoading(s.step2Title, s.loading);

    apiRequest('clickup/workspaces', { token: token }, function (err, data) {
      if (err) {
        setBodyError(s.step2Title, err);
        return;
      }

      var teams = data.teams || [];
      if (teams.length === 0) {
        setBodyError(s.step2Title, 'No workspaces found.');
        return;
      }

      var div = document.createElement('div');
      div.className = 'cm-clickup-wizard-step is-active';

      var h3 = document.createElement('h3');
      h3.textContent = s.step2Title;
      div.appendChild(h3);

      var p = document.createElement('p');
      p.textContent = s.selectWorkspace;
      div.appendChild(p);

      var ul = document.createElement('ul');
      ul.className = 'cm-clickup-items';

      teams.forEach(function (team) {
        var li = document.createElement('li');
        li.textContent = team.name;
        li.dataset.id = team.id;
        li.addEventListener('click', function () {
          ul.querySelectorAll('li').forEach(function (el) { el.classList.remove('is-selected'); });
          li.classList.add('is-selected');
          workspaceId = team.id;
          workspaceName = team.name;
          var saveBtn = footer.querySelector('.button-primary');
          if (saveBtn) {
            saveBtn.disabled = false;
          }
          renderStep(2);
        });
        ul.appendChild(li);
      });

      div.appendChild(ul);
      body.innerHTML = '';
      body.appendChild(div);
    });
  }

  function renderSpacesStep() {
    setBodyLoading(s.step3Title, s.loading);

    apiRequest('clickup/spaces', { token: token, workspace_id: workspaceId }, function (err, data) {
      if (err) {
        setBodyError(s.step3Title, err);
        return;
      }

      var spaces = data.spaces || [];
      if (spaces.length === 0) {
        setBodyError(s.step3Title, 'No spaces found.');
        return;
      }

      var div = document.createElement('div');
      div.className = 'cm-clickup-wizard-step is-active';

      var h3 = document.createElement('h3');
      h3.textContent = s.step3Title;
      div.appendChild(h3);

      var p = document.createElement('p');
      p.textContent = s.selectSpace;
      div.appendChild(p);

      var ul = document.createElement('ul');
      ul.className = 'cm-clickup-items';

      spaces.forEach(function (space) {
        var li = document.createElement('li');
        li.textContent = space.name;
        li.dataset.id = space.id;
        li.addEventListener('click', function () {
          ul.querySelectorAll('li').forEach(function (el) { el.classList.remove('is-selected'); });
          li.classList.add('is-selected');
          spaceId = space.id;
          spaceName = space.name;
          renderStep(3);
        });
        ul.appendChild(li);
      });

      div.appendChild(ul);
      body.innerHTML = '';
      body.appendChild(div);
    });
  }

  function renderFoldersStep() {
    setBodyLoading(s.step4Title, s.loading);

    apiRequest('clickup/folders', { token: token, space_id: spaceId }, function (err, data) {
      if (err) {
        setBodyError(s.step4Title, err);
        return;
      }

      var folders = data.folders || [];
      var hasFolders = folders.length > 0;

      var div = document.createElement('div');
      div.className = 'cm-clickup-wizard-step is-active';

      var h3 = document.createElement('h3');
      h3.textContent = s.step4Title;
      div.appendChild(h3);

      if (hasFolders) {
        var p = document.createElement('p');
        p.textContent = s.selectFolder;
        div.appendChild(p);

        var ul = document.createElement('ul');
        ul.className = 'cm-clickup-items';

        folders.forEach(function (folder) {
          var li = document.createElement('li');
          li.textContent = folder.name;
          li.dataset.id = folder.id;
          li.addEventListener('click', function () {
            ul.querySelectorAll('li').forEach(function (el) { el.classList.remove('is-selected'); });
            li.classList.add('is-selected');
            folderId = folder.id;
            folderName = folder.name;
            renderStep(4);
          });
          ul.appendChild(li);
        });

        div.appendChild(ul);
      }

      var skip = document.createElement('p');
      skip.className = 'cm-clickup-skip-folder';
      var skipLink = document.createElement('a');
      skipLink.textContent = 'Use folderless lists instead';
      skipLink.addEventListener('click', function (e) {
        e.preventDefault();
        folderId = '';
        folderName = '';
        renderStep(4);
      });
      skip.appendChild(skipLink);
      div.appendChild(skip);

      body.innerHTML = '';
      body.appendChild(div);
    });
  }

  function renderListsStep() {
    setBodyLoading(s.step5Title, s.loading);

    var endpoint = folderId ? 'clickup/lists' : 'clickup/folderless-lists';
    var params = folderId ? { token: token, folder_id: folderId } : { token: token, space_id: spaceId };

    apiRequest(endpoint, params, function (err, data) {
      if (err) {
        setBodyError(s.step5Title, err);
        return;
      }

      var lists = data.lists || [];
      if (lists.length === 0) {
        setBodyError(s.step5Title, 'No lists found.');
        return;
      }

      var div = document.createElement('div');
      div.className = 'cm-clickup-wizard-step is-active';

      var h3 = document.createElement('h3');
      h3.textContent = s.step5Title;
      div.appendChild(h3);

      var p = document.createElement('p');
      p.textContent = s.selectList;
      div.appendChild(p);

      var ul = document.createElement('ul');
      ul.className = 'cm-clickup-items';

      lists.forEach(function (list) {
        var li = document.createElement('li');
        li.textContent = list.name;
        li.dataset.id = list.id;
        li.addEventListener('click', function () {
          ul.querySelectorAll('li').forEach(function (el) { el.classList.remove('is-selected'); });
          li.classList.add('is-selected');
          listId = list.id;
          listName = list.name;
          var saveBtn = footer.querySelector('.button-primary');
          if (saveBtn) {
            saveBtn.disabled = false;
          }
        });
        ul.appendChild(li);
      });

      div.appendChild(ul);
      body.innerHTML = '';
      body.appendChild(div);
    });
  }

  function setBodyLoading(title, message) {
    body.innerHTML = '';
    var div = document.createElement('div');
    div.className = 'cm-clickup-wizard-step is-active';

    var h3 = document.createElement('h3');
    h3.textContent = title;
    div.appendChild(h3);

    var p = document.createElement('p');
    p.className = 'cm-clickup-wizard-loading';
    p.textContent = message;
    div.appendChild(p);

    body.appendChild(div);
  }

  function setBodyError(title, message) {
    body.innerHTML = '';
    var div = document.createElement('div');
    div.className = 'cm-clickup-wizard-step is-active';

    var h3 = document.createElement('h3');
    h3.textContent = title;
    div.appendChild(h3);

    var err = document.createElement('div');
    err.className = 'cm-clickup-wizard-error';
    err.textContent = typeof message === 'string' ? message : s.error;
    div.appendChild(err);

    body.appendChild(div);
  }

  function apiRequest(endpoint, params, callback) {
    var url = restUrl + endpoint + '?_wpnonce=' + encodeURIComponent(nonce);

    var keys = Object.keys(params);
    keys.forEach(function (k) {
      url += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(params[k]);
    });

    var xhr = new XMLHttpRequest();
    xhr.open('GET', url, true);
    xhr.setRequestHeader('X-WP-Nonce', nonce);

    xhr.onload = function () {
      if (xhr.status >= 200 && xhr.status < 300) {
        try {
          var data = JSON.parse(xhr.responseText);
          callback(null, data);
        } catch (e) {
          callback(s.error, null);
        }
      } else {
        var msg = s.error;
        try {
          var errData = JSON.parse(xhr.responseText);
          msg = errData.message || msg;
        } catch (e) {}
        callback(msg, null);
      }
    };

    xhr.onerror = function () {
      callback(s.error, null);
    };

    xhr.send();
  }

  function validateToken() {
    var input = document.getElementById('cm-clickup-token-input');
    if (!input) return;

    token = input.value.trim();
    if (!token) return;

    var validateBtn = footer.querySelector('.button-primary');
    if (validateBtn) {
      validateBtn.disabled = true;
      validateBtn.textContent = s.validating;
    }

    apiRequest('clickup/workspaces', { token: token }, function (err, data) {
      if (validateBtn) {
        validateBtn.disabled = false;
        validateBtn.textContent = s.validate;
      }

      if (err || !data || !data.teams) {
        var errDiv = document.createElement('div');
        errDiv.className = 'cm-clickup-wizard-error';
        errDiv.textContent = s.invalidToken;

        var existing = body.querySelector('.cm-clickup-wizard-error');
        if (existing) {
          existing.parentNode.removeChild(existing);
        }
        body.appendChild(errDiv);
        return;
      }

      renderStep(1);
    });
  }

  function saveConnection() {
    if (!listId) return;

    document.getElementById('cm-clickup-token').value = token;
    document.getElementById('cm-clickup-list-id').value = listId;
    document.getElementById('cm-clickup-workspace-id').value = workspaceId;
    document.getElementById('cm-clickup-workspace-name').value = workspaceName;
    document.getElementById('cm-clickup-space-id').value = spaceId;
    document.getElementById('cm-clickup-space-name').value = spaceName;
    document.getElementById('cm-clickup-folder-id').value = folderId;
    document.getElementById('cm-clickup-folder-name').value = folderName;
    document.getElementById('cm-clickup-list-name').value = listName;

    var status = document.getElementById('cm-clickup-status');
    if (status) {
      status.innerHTML = 'Connected to: <strong>' + workspaceName + '</strong> &rarr; <strong>' + listName + '</strong>';
    }

    destroyWizard();
  }

  function init() {
    var btn = document.getElementById('cm-clickup-connect-btn');
    if (!btn) return;

    btn.addEventListener('click', function (e) {
      e.preventDefault();
      createWizard();
      renderStep(0);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();

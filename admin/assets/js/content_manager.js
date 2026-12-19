
(() => {
  const $ = (id) => document.getElementById(id);
  const route = $('route'), method = $('method'), query = $('query'), body = $('body');
  const result = $('result'), status = $('status');

  const samples = {
    'admin.modules': {
      role_id: 2,
      module_no: 1,
      title: 'HTML Foundations',
      description: 'Simple English introduction to HTML.',
      status: 'draft'
    },

    'admin.topics': {
      module_id: 1,
      topic_no: 1,
      title: 'Introduction to HTML',
      summary: 'Understand the purpose and structure of HTML.',
      status: 'draft'
    },

    'admin.notes': {
      topic_id: 1,
      section_type: 'explanation',
      title: 'What is HTML?',
      body: 'HTML is the standard markup language used to structure web pages.',
      display_order: 1,
      status: 'draft'
    },

    'admin.resources': {
      type: 'youtube',
      role_id: 2,
      module_id: null,
      topic_id: null,
      title: 'HTML learning video',
      video_url: 'https://www.youtube.com/watch?v=example',
      channel_name: 'Channel name',
      description: 'Introductory resource',
      display_order: 1,
      status: 'draft'
    },

    'admin.questions': {
      role_id: 2,
      module_id: null,
      topic_id: null,
      skill_id: null,
      question_text: 'Which tag creates the main heading in HTML?',
      option_a: '<h1>',
      option_b: '<p>',
      option_c: '<head>',
      option_d: '<title>',
      correct_option: 'A',
      difficulty: 'Easy',
      question_type: 'conceptual',
      marks: 1,
      explanation: 'The h1 element represents the highest-level heading.'
    },

    'admin.questions.bulk_status': {
      item_ids: [1, 2, 3],
      status: 'published'
    },

    // Mapping fields are optional.
    // Use actual IDs only after verifying the correct module, topic and skill.
    'admin.questions.bulk_import': {
      role_id: 2,
      status: 'draft',
      questions: [
        {
          module_id: null,
          topic_id: null,
          skill_id: null,
          question_text: 'Which tag creates a paragraph?',
          option_a: '<p>',
          option_b: '<h1>',
          option_c: '<div>',
          option_d: '<br>',
          correct_option: 'A',
          difficulty: 'Easy',
          question_type: 'conceptual',
          marks: 1,
          explanation: 'The p element represents a paragraph.'
        }
      ]
    },

    'admin.sets': {
      action: 'auto_build',
      role_id: 2
    },

    'admin.mini_tests': {
      topic_id: 1,
      title: 'HTML Basics Mini-test',
      status: 'draft'
    },

    'admin.mini_test_questions': {
      mini_test_id: 1,
      question_text: 'What does HTML stand for?',
      option_a: 'HyperText Markup Language',
      option_b: 'HighText Machine Language',
      option_c: 'Hyper Transfer Markup Link',
      option_d: 'Home Tool Markup Language',
      correct_option: 'A',
      explanation: 'HTML stands for HyperText Markup Language.',
      display_order: 1,
      status: 'draft'
    },

    'admin.role_availability': {
      role_id: 2,
      availability: 'available',
      display_order: 1
    }
  };

  const getMethods = new Set([
    'admin.modules',
    'admin.topics',
    'admin.notes',
    'admin.resources',
    'admin.questions',
    'admin.sets',
    'admin.mini_tests',
    'admin.mini_test_questions',
    'admin.question_bank_status',
    'admin.skills',
    'admin.students',
    'admin.attempts',
    'admin.legacy_questions'
  ]);

  function setStatus(text, kind = '') {
    status.textContent = text;
    status.className = 'studio-status ' + kind;
  }

  function pretty(value) {
    result.textContent = JSON.stringify(value, null, 2);
  }

  function updateMethod() {
    if (getMethods.has(route.value)) {
      method.value = 'GET';
    } else if (
      route.value === 'admin.questions.bulk_status' ||
      route.value === 'admin.questions.bulk_import'
    ) {
      method.value = 'POST';
    } else if (route.value === 'admin.role_availability') {
      method.value = 'PATCH';
    } else {
      method.value = 'GET';
    }

    method.disabled = route.value === 'admin.legacy_questions';
  }

  function loadSample() {
    body.value = samples[route.value]
      ? JSON.stringify(samples[route.value], null, 2)
      : '{}';

    query.value =
      route.value === 'admin.skills' ? 'role_id=2' :
      route.value === 'admin.questions' ? 'role_id=2' :
      route.value === 'admin.sets' ? 'role_id=2' :
      route.value === 'admin.modules' ? '' :
      route.value === 'admin.topics' ? 'module_id=1' :
      route.value === 'admin.notes' ? 'topic_id=1' :
      route.value === 'admin.mini_test_questions' ? 'mini_test_id=1' :
      '';
  }

  async function request(verb) {
    const chosen = verb || method.value;
    const q = query.value.trim();

    const url = new URL('api_proxy.php', window.location.href);
    url.searchParams.set('endpoint', 'v2');
    url.searchParams.set('route', route.value);

    if (chosen === 'GET' && q) {
      q.split('&').forEach(part => {
        const [k, ...v] = part.split('=');
        if (k) {
          url.searchParams.set(
            decodeURIComponent(k),
            decodeURIComponent(v.join('='))
          );
        }
      });
    }

    let payload;

    if (chosen !== 'GET') {
      try {
        payload = JSON.parse(body.value || '{}');
      } catch (e) {
        setStatus('JSON body is invalid: ' + e.message, 'error');
        return;
      }
    }

    $('send').disabled = true;
    $('load').disabled = true;

    setStatus('Sending request...');

    try {
      const headers = {
        'Accept': 'application/json'
      };

      if (chosen !== 'GET') {
        headers['Content-Type'] = 'application/json';
        headers['X-CSRF-Token'] = window.ADMIN_CSRF || '';
      }

      const response = await fetch(url.toString(), {
        method: chosen,
        headers,
        body: chosen === 'GET' ? undefined : JSON.stringify(payload),
        credentials: 'same-origin'
      });

      const raw = await response.text();

      let parsed;

      try {
        parsed = JSON.parse(raw);
      } catch (e) {
        parsed = {
          raw_response: raw
        };
      }

      pretty({
        http_status: response.status,
        response: parsed
      });

      if (response.ok && parsed.status !== false) {
        setStatus('Request completed successfully.', 'success');
      } else {
        setStatus('Request failed. Read the API response for details.', 'error');
      }

    } catch (e) {
      pretty({
        error: e.message
      });

      setStatus(
        'Network request failed. Check Apache, PHP and the admin session.',
        'error'
      );

    } finally {
      $('send').disabled = false;
      $('load').disabled = false;
    }
  }

  route.addEventListener('change', () => {
    updateMethod();
    loadSample();
  });

  $('sample').addEventListener('click', loadSample);

  $('send').addEventListener('click', () => request());

  $('load').addEventListener('click', () => request('GET'));

  document.querySelectorAll('[data-template]').forEach(btn => {
    btn.addEventListener('click', () => {
      route.value = btn.dataset.template;
      updateMethod();
      loadSample();
    });
  });

  updateMethod();
  loadSample();

})();

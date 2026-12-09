// Confirm dialogs on destructive forms
document.querySelectorAll('form[data-confirm]').forEach(form => {
  form.addEventListener('submit', event => {
    if (!window.confirm(form.dataset.confirm)) event.preventDefault();
  });
});

// Default minimum date to today on date inputs without an explicit min
document.querySelectorAll('input[type="date"]').forEach(input => {
  if (!input.min) {
    const now = new Date();
    input.min = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
  }
});

// Password visibility toggles
document.querySelectorAll('[data-password-toggle]').forEach(toggle => {
  toggle.addEventListener('click', () => {
    const input = toggle.parentElement.querySelector('input');
    const visible = input.type === 'password';
    input.type = visible ? 'text' : 'password';
    toggle.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
    toggle.classList.toggle('is-visible', visible);
  });
});

// ==========================================================================
// BOOKING & AUTH MODALS (LANDING / GUEST FLOW)
// ==========================================================================

const bookingModal = document.querySelector('#booking-modal');
const authModal = document.querySelector('#auth-modal');
const initialAuthMode = new URLSearchParams(window.location.search).get('auth');

if (bookingModal) {
  const openModal = () => {
    bookingModal.classList.add('is-open');
    bookingModal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-open');
  };

  const closeModal = () => {
    bookingModal.classList.remove('is-open');
    bookingModal.setAttribute('aria-hidden', 'true');
    if (!authModal?.classList.contains('is-open')) {
      document.body.classList.remove('modal-open');
    }
  };

  document.querySelectorAll('[data-open-booking]').forEach(button => {
    button.addEventListener('click', () => {
      openModal();
      bookingModal.querySelector('.modal-close')?.focus();
    });
  });

  window.setTimeout(() => {
    if (!authModal?.classList.contains('is-open') && !initialAuthMode) {
      openModal();
    }
  }, 250);

  bookingModal.querySelectorAll('[data-close-booking]').forEach(button => {
    button.addEventListener('click', closeModal);
  });

  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && bookingModal.classList.contains('is-open')) {
      closeModal();
    }
  });
}

if (authModal) {
  const panels = Array.from(authModal.querySelectorAll('[data-auth-panel]'));
  const title = authModal.querySelector('#auth-modal-title');
  const eyebrow = authModal.querySelector('#auth-modal-eyebrow');
  const description = authModal.querySelector('#auth-modal-description');
  let returnFocus = null;

  const closeAuthModal = () => {
    authModal.classList.remove('is-open');
    authModal.setAttribute('aria-hidden', 'true');

    if (!bookingModal?.classList.contains('is-open')) {
      document.body.classList.remove('modal-open');
    }

    if (returnFocus?.isConnected) returnFocus.focus();
  };

  const openAuthModal = (mode, source) => {
    const activePanel = panels.find(panel => panel.dataset.authPanel === mode);
    if (!activePanel) return;

    returnFocus = source;

    if (bookingModal?.classList.contains('is-open')) {
      bookingModal.classList.remove('is-open');
      bookingModal.setAttribute('aria-hidden', 'true');
    }

    panels.forEach(panel => {
      panel.hidden = panel !== activePanel;
      const alertBox = panel.querySelector('[data-auth-error]');
      if (alertBox) {
        alertBox.className = 'alert error';
        alertBox.hidden = true;
        alertBox.textContent = '';
      }
    });

    const headings = {
      login: ['Sign in', 'WELCOME BACK', 'Sign in to manage your court time.'],
      register: ['Create your player account', 'JOIN THE GAME', 'A few details and you’re ready to book.'],
      admin: ['Administrator sign in', 'STAFF ACCESS', 'Use your authorized PaddlePlay administrator account.']
    };

    if (headings[mode]) {
      [title.textContent, eyebrow.textContent, description.textContent] = headings[mode];
    }

    authModal.classList.add('is-open');
    authModal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-open');
    activePanel.querySelector('input:not([type="hidden"])')?.focus();
  };

  document.querySelectorAll('[data-auth-modal]').forEach(link => {
    link.addEventListener('click', event => {
      event.preventDefault();
      openAuthModal(link.dataset.authModal, link);
    });
  });

  authModal.querySelectorAll('[data-close-auth]').forEach(button => {
    button.addEventListener('click', closeAuthModal);
  });

  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && authModal.classList.contains('is-open')) {
      closeAuthModal();
    }
  });

  authModal.querySelectorAll('[data-auth-form]').forEach(form => {
    form.addEventListener('submit', async event => {
      event.preventDefault();

      const panel = form.closest('[data-auth-panel]');
      const error = panel.querySelector('[data-auth-error]');
      const submit = form.querySelector('button[type="submit"], button:not([type])');

      error.className = 'alert error';
      error.hidden = true;
      error.textContent = '';
      submit.disabled = true;

      try {
        const response = await fetch(form.action, {
          method: 'POST',
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'application/json'
          },
          body: new FormData(form)
        });

        const result = await response.json().catch(() => null);

        if (!result) {
          throw new Error('Could not process the response. Please refresh and try again.');
        }

        if (!response.ok) {
          throw new Error(result.error || 'The form could not be submitted.');
        }

        // Automatically switch to the Login modal after account creation
        if (result.openModal) {
          form.reset();
          openAuthModal(result.openModal, returnFocus);

          const targetPanel = panels.find(p => p.dataset.authPanel === result.openModal);
          const targetAlert = targetPanel?.querySelector('[data-auth-error]');
          if (targetAlert && result.message) {
            targetAlert.className = 'alert success';
            targetAlert.textContent = result.message;
            targetAlert.hidden = false;
          }
          return;
        }

        if (!result.redirect) {
          throw new Error('The server did not confirm the sign-in or registration.');
        }

        window.location.assign(result.redirect);
      } catch (requestError) {
        error.className = 'alert error';
        error.textContent = requestError instanceof Error
          ? requestError.message
          : 'The request failed. Please try again.';
        error.hidden = false;
      } finally {
        submit.disabled = false;
      }
    });
  });

  // Auto-open auth modal if ?auth=login or ?auth=register is in the URL
  if (initialAuthMode && ['login', 'register', 'admin'].includes(initialAuthMode)) {
    openAuthModal(initialAuthMode, null);
    const cleanUrl = new URL(window.location.href);
    cleanUrl.searchParams.delete('auth');
    window.history.replaceState({}, '', cleanUrl.toString());
  }
}

// ==========================================================================
// SCROLL REVEAL & PAGE TRANSITIONS
// ==========================================================================

document.documentElement.classList.add('motion-ready');

const revealItems = document.querySelectorAll(
  '.lp-v3-card, .page-top, .stat-card, .content-heading, .court-card, .next-booking, .recent-panel, .table-card, .schedule-card, .payment-section, .profile-card, .admin-court-card'
);

revealItems.forEach(item => item.classList.add('reveal'));

if ('IntersectionObserver' in window) {
  const revealObserver = new IntersectionObserver(entries => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.classList.add('is-visible');
        revealObserver.unobserve(entry.target);
      }
    });
  }, { threshold: 0.1 });

  revealItems.forEach(item => revealObserver.observe(item));
} else {
  revealItems.forEach(item => item.classList.add('is-visible'));
}

// Smooth exit fade when navigating between logged-in app pages
if (document.body.classList.contains('app-page') && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
  document.querySelectorAll('.topbar a[href], .admin-topbar a[href]').forEach(link => {
    link.addEventListener('click', event => {
      const href = link.getAttribute('href');
      if (!href || href.startsWith('#') || link.target === '_blank' || event.metaKey || event.ctrlKey) return;
      event.preventDefault();
      document.body.classList.add('is-leaving');
      window.setTimeout(() => {
        window.location.href = href;
      }, 160);
    });
  });
}

// ==========================================================================
// COURT BOOKING & EDIT FORMS (book.php & edit_reservation.php)
// ==========================================================================

const bookingForm = document.querySelector('#booking-form');

if (bookingForm) {
  const court = bookingForm.querySelector('#booking-court');
  const date = bookingForm.querySelector('#booking-date');
  const selectedSlot = bookingForm.querySelector('#booking-time-slot');
  const duration = bookingForm.querySelector('#booking-duration');
  const paymentMethod = bookingForm.querySelector('#payment-method');
  const confirmPayment = bookingForm.querySelector('#confirm-payment');

  const summaryCourt = document.querySelector('#summary-court');
  const summaryDate = document.querySelector('#summary-date');
  const summaryTime = document.querySelector('#summary-time');
  const summaryPrice = document.querySelector('#summary-price');
  const paymentStatus = document.querySelector('#payment-status');

  const slots = Array.from(bookingForm.querySelectorAll('.time-slot'));
  let selectedHours = [];

  const formatTime = time => {
    const [hour, minute] = time.split(':').map(Number);
    return new Date(2000, 0, 1, hour, minute).toLocaleTimeString(undefined, {
      hour: 'numeric',
      minute: '2-digit'
    });
  };

  const updatePaymentSummary = () => {
    if (court && summaryCourt) {
      summaryCourt.textContent = court.selectedOptions[0]?.textContent || 'No court selected';
    }

    if (date && summaryDate && date.value) {
      const [year, month, day] = date.value.split('-').map(Number);
      summaryDate.textContent = new Date(year, month - 1, day).toLocaleDateString(undefined, {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        year: 'numeric'
      });
    }

    const firstSlot = slots.find(item => item.dataset.time === selectedSlot.value && !item.disabled);
    const durationHours = selectedHours.length;
    const startHour = firstSlot ? Number(firstSlot.dataset.time.slice(0, 2)) : 0;
    const endTime = firstSlot ? `${String(startHour + durationHours).padStart(2, '0')}:00` : '';

    const total = firstSlot && durationHours
      ? selectedHours.reduce((sum, hour) => {
          const hourSlot = slots.find(item => Number(item.dataset.time.slice(0, 2)) === hour);
          return sum + (Number(hourSlot?.dataset.price) || 0);
        }, 0)
      : 0;

    if (summaryTime) {
      summaryTime.textContent = firstSlot && durationHours
        ? `${formatTime(firstSlot.dataset.time)} – ${formatTime(endTime)} (${durationHours} ${durationHours === 1 ? 'hour' : 'hours'})`
        : 'Select an available slot';
    }

    if (summaryPrice) {
      summaryPrice.textContent = firstSlot && durationHours
        ? `₱${total.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
        : 'Select a slot';
    }

    const hasPaymentChoice = !paymentMethod || Boolean(paymentMethod.value);
    const canConfirm = Boolean(firstSlot && durationHours && hasPaymentChoice);

    if (confirmPayment) {
      confirmPayment.disabled = !canConfirm;
    }

    if (paymentStatus && paymentMethod) {
      paymentStatus.textContent = !firstSlot || !paymentMethod.value
        ? 'Pending selection'
        : paymentMethod.value === 'online'
          ? 'Online payment coming soon'
          : 'Pending verification';
    }
  };

  const setSelectedHours = hours => {
    selectedHours = hours;
    selectedSlot.value = hours.length ? `${String(hours[0]).padStart(2, '0')}:00` : '';
    duration.value = String(hours.length);

    slots.forEach(slot => {
      slot.classList.toggle('selected', hours.includes(Number(slot.dataset.time.slice(0, 2))));
    });

    updatePaymentSummary();
  };

  // Reload availability when court or date changes
  [court, date].forEach(control => {
    control?.addEventListener('change', () => {
      const editId = bookingForm.dataset.editId;
      const params = new URLSearchParams({
        court_id: court.value,
        date: date.value
      });
      if (editId) params.set('id', editId);
      window.location.href = `${editId ? 'edit_reservation.php' : 'book.php'}?${params.toString()}`;
    });
  });

  // Contiguous multi-hour slot selection
  slots.forEach(slot => {
    slot.addEventListener('click', () => {
      if (slot.disabled) return;

      const hour = Number(slot.dataset.time.slice(0, 2));

      if (!selectedHours.length) {
        setSelectedHours([hour]);
        return;
      }

      const first = selectedHours[0];
      const last = selectedHours[selectedHours.length - 1];

      if (selectedHours.includes(hour)) {
        if (selectedHours.length === 1) {
          setSelectedHours([]);
        } else if (hour === first) {
          setSelectedHours(selectedHours.slice(1));
        } else if (hour === last) {
          setSelectedHours(selectedHours.slice(0, -1));
        }
        return;
      }

      if (hour === first - 1) {
        setSelectedHours([hour, ...selectedHours]);
      } else if (hour === last + 1) {
        setSelectedHours([...selectedHours, hour]);
      } else {
        setSelectedHours([hour]);
      }
    });
  });

  paymentMethod?.addEventListener('change', updatePaymentSummary);

  // Restore valid pre-selected hours on load
  const initialStartHour = Number(selectedSlot.value.slice(0, 2));
  const initialDuration = Number(duration.value);

  if (selectedSlot.value && initialDuration > 0) {
    const initialHours = Array.from({ length: initialDuration }, (_, i) => initialStartHour + i);
    const validSelection = initialHours.every(hour => {
      const slot = slots.find(item => Number(item.dataset.time.slice(0, 2)) === hour);
      return slot && !slot.disabled;
    });

    setSelectedHours(validSelection ? initialHours : []);
  } else {
    setSelectedHours([]);
  }
}

// ==========================================================================
// ADMIN / EDIT RESERVATION DURATION OPTIONS
// ==========================================================================

document.querySelectorAll('form:not(#booking-form)').forEach(form => {
  const startTime = form.querySelector('select[name="time_slot"]');
  const duration = form.querySelector('select[name="duration_hours"]');

  if (!startTime || !duration) return;

  const updateDurationOptions = () => {
    const previousDuration = Number(duration.value) || 1;
    const maxDuration = 24 - Number(startTime.value.slice(0, 2));

    duration.replaceChildren();

    for (let hours = 1; hours <= maxDuration; hours++) {
      const option = document.createElement('option');
      option.value = String(hours);
      option.textContent = `${hours} ${hours === 1 ? 'hour' : 'hours'}`;
      option.selected = hours === Math.min(previousDuration, maxDuration);
      duration.append(option);
    }
  };

  startTime.addEventListener('change', updateDurationOptions);
  updateDurationOptions();
});
(function () {
  'use strict';

  // This site has no account, dashboard, or administrative API.
  const SQD = [
    { short: 'Overall satisfaction', en: 'I am satisfied with the service that I availed.', tl: 'Ako ay nasiyahan sa serbisyong aking natanggap.' },
    { short: 'Reasonable time', en: 'I spent a reasonable amount of time for my transaction.', tl: 'Ako ay gumugol ng makatwirang oras para sa aking transaksiyon.' },
    { short: 'Followed requirements', en: 'The office followed steps and requirements for service.', tl: 'Sinunod ng opisina ang itinakdang mga hakbang at mga kinakailangan sa serbisyo.' },
    { short: 'Easy, simple steps', en: 'The steps (including payment) I needed to do for my transaction were easy and simple.', tl: 'Madali at simple ang mga hakbang (kasama ang pagbabayad) na aking kinailangang gawin para sa aking transaksiyon.' },
    { short: 'Information easy to find', en: 'I easily found information about my transaction from the office or its website.', tl: 'Madali akong nakahanap ng impormasyon tungkol sa aking transaksiyon mula sa opisina o sa opisyal nitong website.' },
    { short: 'Value for money', en: 'The amount I paid for my transaction is value for money.', tl: 'Makatwiran ang halagang aking binayaran para sa aking transaksiyon.' },
    { short: 'Fair to everyone', en: 'I feel the office was fair to everyone during my transaction.', tl: 'Naniniwala ako na naging patas ang opisina sa lahat sa proseso ng aking transaksiyon.' },
    { short: 'Courteous, helpful staff', en: 'I was treated courteously by the staff, and (if asked for help) the staff was helpful.', tl: 'Magalang at matulungin ang mga kawani ng opisina sa aking transaksiyon.' },
    { short: 'Got what I needed', en: 'I got what I needed from the service provider / office, or (if denied) denial of request was sufficiently explained to me.', tl: 'Nakuha ko ang aking kailangan mula sa opisina, o kung hindi man, ito ay naipaliwanag nang malinaw sa akin.' },
    { short: 'Adequate facilities', en: 'The office facilities, equipment, and related resources available were adequate for my transaction.', tl: 'Ang mga pasilidad, kagamitan, at iba pang kinakailangang resources ng opisina ay sapat para sa aking transaksiyon.' },
    { short: 'Clean, well-maintained', en: 'The office was clean and well-maintained.', tl: 'Malinis at maayos ang kalagayan ng opisina.' }
  ];
  const esc = value => String(value == null ? '' : value).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
  const Store = {
    form: null,
    lists: null,
    structure: null,
    hierarchy: null,
    unitKind(office) { return (this.structure.find(item => item.office === office) || {}).unitKind || 'office'; },
    async addSubmission(record) {
      const response = await fetch('api.php?action=submit', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        cache: 'no-store',
        credentials: 'same-origin',
        body: JSON.stringify(record)
      });
      let result;
      try { result = await response.json(); } catch (_) { throw new Error('The server did not return a valid response. Please try again.'); }
      if (!response.ok) throw new Error(result.error || 'Could not save your response. Please try again.');
      return result;
    }
  };
  window.OME = { Store, SQD, esc, views: {} };

  window.addEventListener('DOMContentLoaded', async () => {
    const view = document.getElementById('view');
    try {
      const response = await fetch('api.php?action=form', { cache: 'no-store', credentials: 'same-origin' });
      if (!response.ok) throw new Error('The survey is temporarily unavailable. Please try again later.');
      const data = await response.json();
      if (!data.form || !data.lists || !Array.isArray(data.form.structure)) throw new Error('The survey data is incomplete. Please try again later.');
      Store.form = data.form;
      Store.lists = data.lists;
      Store.structure = data.form.structure;
      Store.hierarchy = Object.fromEntries(Store.structure.map(item => [item.office, item.units]));
      if (typeof window.OME.views.evaluate !== 'function') throw new Error('The questionnaire could not load. Please refresh this page.');
      window.OME.views.evaluate(view);
      document.title = 'Client Satisfaction Survey | OME, MSU–General Santos';
    } catch (error) {
      view.innerHTML = '<div class="survey"><div class="card load-error"><h1>Survey unavailable</h1><p id="loadMessage"></p><button type="button" class="btn" id="retryLoad">Try again</button></div></div>';
      document.getElementById('loadMessage').textContent = error.message || 'Please try again later.';
      document.getElementById('retryLoad').addEventListener('click', () => location.reload());
    }
  });
})();

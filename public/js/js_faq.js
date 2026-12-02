function setFaqOpen(card, open) {
    var question = card.querySelector('.faq-q');
    var answer = card.querySelector('.faq-a');
    card.classList.toggle('open', open);
    question.setAttribute('aria-expanded', String(open));
    answer.setAttribute('aria-hidden', String(!open));
    answer.toggleAttribute('inert', !open);
    answer.style.maxHeight = open ? answer.scrollHeight + 'px' : '0';
}

function toggleFaq(i) {
    var cards = document.querySelectorAll('.faq-card');
    cards.forEach(function(c, idx) {
        setFaqOpen(c, idx === i && !c.classList.contains('open'));
    });
}

function filterCategory(cat, el) {
    document.querySelectorAll('.faq-tab').forEach(function(t) { t.classList.remove('active'); });
    el.classList.add('active');
    // close all
    document.querySelectorAll('.faq-card').forEach(function(c) {
        setFaqOpen(c, false);
    });
    var vis = 0;
    document.querySelectorAll('.faq-card').forEach(function(c) {
        if (cat === 'All' || c.dataset.category === cat) { c.style.display = ''; vis++; }
        else { c.style.display = 'none'; }
    });
    document.getElementById('noResultsMsg').style.display = vis ? 'none' : 'block';
}

function filterFaqs() {
    var q = document.getElementById('faqSearchInput').value.toLowerCase().trim();
    var vis = 0;
    document.querySelectorAll('.faq-card').forEach(function(c) {
        setFaqOpen(c, false);
        var t = c.querySelector('.faq-title').innerText.toLowerCase();
        var a = c.querySelector('.faq-a-inner').innerText.toLowerCase();
        if (t.indexOf(q) > -1 || a.indexOf(q) > -1) { c.style.display = ''; vis++; }
        else { c.style.display = 'none'; }
    });
    document.getElementById('noResultsMsg').style.display = vis ? 'none' : 'block';
}

document.addEventListener('DOMContentLoaded', function() {
    if (typeof gsap !== 'undefined') {
        gsap.from('.faq-controls', {
            y: -14,
            opacity: 0,
            duration: 0.45,
            ease: 'power2.out',
            clearProps: 'transform,opacity'
        });

        gsap.from('.faq-card, .faq-cta-card', {
            y: 20,
            opacity: 0,
            duration: 0.5,
            stagger: 0.05,
            ease: 'power2.out',
            delay: 0.1,
            clearProps: 'transform,opacity'
        });
    }
});

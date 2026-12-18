<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>DocuMind AI — Intelligent Document Search</title>
    <meta name="description" content="Turn your PDF documents into searchable knowledge. Ask questions, compare documents and get AI-generated answers backed by verifiable sources.">
    <meta property="og:type" content="website">
    <meta property="og:title" content="DocuMind AI — Intelligent Document Search">
    <meta property="og:description" content="Your documents. A world of answers. Source-backed AI answers from your own PDFs.">
    <meta property="og:image" content="{{ url('/images/documind-logo.png') }}">
    <meta name="twitter:card" content="summary">

    @include('partials.head-icons')

    {{-- Same storage key as the app so the theme carries over. First visit: dark. --}}
    <script>
        (function () {
            var pref = 'dark';
            try { pref = localStorage.getItem('documind-theme') || 'dark'; } catch (e) {}
            if (['light', 'dark', 'system'].indexOf(pref) === -1) pref = 'dark';
            var theme = pref === 'system'
                ? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
                : pref;
            document.documentElement.dataset.theme = theme;
            document.documentElement.style.colorScheme = theme;
        })();
    </script>
    <style>html[data-theme="dark"]{background:#09090b}html[data-theme="light"]{background:#fafafe}</style>

    {{-- landing.css is imported by landing.js, so Vite attaches it to this entry. --}}
    @vite(['resources/js/landing.js'])
</head>

<body class="lp">
<a class="lp-skip" href="#main">Skip to content</a>

{{-- ============ Navigation ============ --}}
<header class="lp-nav" id="top">
    <div class="lp-container lp-nav-inner">
        <a href="/" class="lp-brand" aria-label="DocuMind AI home">
            <img src="/images/documind-logo-256.png" width="36" height="36" alt="">
            <span>DocuMind AI</span>
        </a>

        <nav class="lp-links" id="lp-menu" aria-label="Primary">
            <a href="#features">Features</a>
            <a href="#how-it-works">How It Works</a>
            <a href="#feedback">Feedback</a>
            <a href="https://github.com/gresapaci/AI-Powered-Document-Search-System" target="_blank" rel="noopener noreferrer">GitHub</a>

            <div class="lp-links-actions">
                <a href="/login" class="lp-btn lp-btn-ghost">Sign In</a>
                <a href="/register" class="lp-btn lp-btn-primary">Get Started</a>
            </div>
        </nav>

        <div class="lp-nav-tools">
            <button type="button" class="lp-icon-btn" id="lp-theme" aria-label="Switch to light mode">
                <svg class="lp-ico-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                <svg class="lp-ico-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5Z"/></svg>
            </button>
            <button type="button" class="lp-icon-btn lp-burger" id="lp-burger" aria-label="Open menu" aria-expanded="false" aria-controls="lp-menu">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
        </div>
    </div>
</header>

<main id="main">

{{-- ============ Hero ============ --}}
<section class="lp-hero">
    <div class="lp-glow" aria-hidden="true"></div>
    <div class="lp-container">
        <div class="lp-hero-copy">
            <h1>Your documents.<br><span class="lp-grad">A world of answers.</span></h1>
            <p class="lp-lead">
                Turn your documents into searchable knowledge. Ask questions,
                discover insights, compare information and receive AI-generated
                answers backed by verifiable sources.
            </p>
            <div class="lp-cta">
                <a href="/register" class="lp-btn lp-btn-primary lp-btn-lg">Get Started</a>
                <a href="#features" class="lp-btn lp-btn-outline lp-btn-lg">Explore Features</a>
            </div>
        </div>

        {{-- Product preview (synthetic content only) --}}
        <div class="lp-window lp-hero-window" role="img" aria-label="Preview of DocuMind AI answering a question with numbered citations and retrieved sources">
            <div class="lp-win-bar" aria-hidden="true"><i></i><i></i><i></i><span>AI Search</span></div>
            <div class="lp-win-body">
                <aside class="lp-win-side" aria-hidden="true">
                    <div class="lp-win-brand"><img src="/images/documind-logo-256.png" alt="" width="22" height="22"> DocuMind AI</div>
                    <span class="is-on">AI Search</span>
                    <span>Documents</span>
                    <span>AI Conversations</span>
                    <span>Search History</span>
                    <span>Analytics</span>
                </aside>
                <div class="lp-win-main" aria-hidden="true">
                    <div class="lp-ask">What is the remote work policy for new employees?</div>
                    <div class="lp-answer">
                        <div class="lp-answer-head"><img src="/images/documind-logo-256.png" alt="" width="22" height="22"><b>AI-generated answer</b><em>Grounded in 3 sources</em></div>
                        <p>New employees may work remotely up to <b>two days per week</b> after completing the 30-day onboarding period <sup>[1]</sup>. Fully remote arrangements require written approval from a department head <sup>[2]</sup>, and equipment is provided by the company <sup>[3]</sup>.</p>
                    </div>
                    <div class="lp-sources">
                        <div><span>1</span><div><b>Employee Handbook 2025</b><small>Page 14 · Remote &amp; Hybrid Work</small></div><em>94%</em></div>
                        <div><span>2</span><div><b>Remote Work Policy</b><small>Page 3 · Eligibility</small></div><em>91%</em></div>
                        <div><span>3</span><div><b>IT Equipment Guidelines</b><small>Page 2 · Home Office</small></div><em>83%</em></div>
                    </div>
                </div>
            </div>
        </div>
        <p class="lp-example-note">Illustrative example with sample data. Not a real document or customer.</p>
    </div>
</section>

{{-- ============ Product preview ============ --}}
<section class="lp-section" id="preview" aria-labelledby="preview-title">
    <div class="lp-container">
        <div class="lp-head">
            <h2 id="preview-title">See answers you can verify</h2>
            <p>Every answer points back to the exact passage it came from.</p>
            <p class="lp-example-note">Illustrative examples with sample data.</p>
        </div>

        <div class="lp-preview-grid">
            <article class="lp-card lp-pv">
                <h3>Citations you can open</h3>
                <p>Select a citation to jump to the source page, with the supporting passage highlighted in the PDF when the text can be matched.</p>
                <div class="lp-pdf" role="img" aria-label="A PDF page with the cited passage highlighted">
                    <div class="lp-pdf-bar" aria-hidden="true"><span>Employee Handbook 2025.pdf</span><span>Page 14 / 62</span></div>
                    <div class="lp-pdf-page" aria-hidden="true">
                        <h4>4.2 Remote &amp; Hybrid Work</h4>
                        <span class="l"></span><span class="l s"></span>
                        <p class="hl"><mark>New employees may work remotely up to two days per week after completing the 30-day onboarding period.</mark></p>
                        <span class="l"></span><span class="l"></span><span class="l s"></span>
                        <span class="l"></span><span class="l s"></span>
                    </div>
                </div>
            </article>

            <article class="lp-card lp-pv">
                <h3>Conversations with follow-ups</h3>
                <p>Keep asking. DocuMind AI remembers the thread, so follow-up questions stay in context.</p>
                <div class="lp-chat" role="img" aria-label="A conversation with a follow-up question and a cited answer">
                    <div class="lp-msg lp-msg-user" aria-hidden="true">Summarize the onboarding requirements.</div>
                    <div class="lp-msg lp-msg-ai" aria-hidden="true"><img src="/images/documind-logo-256.png" alt="" width="20" height="20"><div>Onboarding lasts 30 days and includes security training and a manager check-in <sup>[1]</sup>.</div></div>
                    <div class="lp-msg lp-msg-user" aria-hidden="true">And who approves remote exceptions?</div>
                    <div class="lp-msg lp-msg-ai" aria-hidden="true"><img src="/images/documind-logo-256.png" alt="" width="20" height="20"><div>A department head must approve them in writing <sup>[2]</sup>.</div></div>
                </div>
            </article>
        </div>
    </div>
</section>

{{-- ============ Features ============ --}}
<section class="lp-section lp-alt" id="features" aria-labelledby="features-title">
    <div class="lp-container">
        <div class="lp-head">
            <h2 id="features-title">Everything you need to work with documents</h2>
            <p>Built for accuracy first: answers are grounded in your own PDFs.</p>
        </div>

        <div class="lp-features">
            <article class="lp-card"><span class="lp-num">01</span><h3>Intelligent Document Search</h3><p>Ask in natural language and find the right passage without remembering exact keywords.</p></article>
            <article class="lp-card"><span class="lp-num">02</span><h3>Hybrid Semantic and Keyword Retrieval</h3><p>Vector similarity and full-text matching are combined so both meaning and exact terms count.</p></article>
            <article class="lp-card"><span class="lp-num">03</span><h3>AI Conversations and Follow-ups</h3><p>Hold a continuous conversation about your documents and refine questions as you go.</p></article>
            <article class="lp-card"><span class="lp-num">04</span><h3>Source Citations and PDF Highlighting</h3><p>Numbered citations link to the source page and highlight the supporting text where it can be matched.</p></article>
            <article class="lp-card"><span class="lp-num">05</span><h3>Document Summarization</h3><p>Generate concise summaries of long documents and get to the key points quickly.</p></article>
            <article class="lp-card"><span class="lp-num">06</span><h3>Multi-document Comparison</h3><p>Compare documents side by side to see where they agree and where they differ.</p></article>
            <article class="lp-card"><span class="lp-num">07</span><h3>Workspace Collaboration and Role-based Access</h3><p>Invite teammates to a workspace as members or viewers, with owner and admin controls.</p></article>
            <article class="lp-card"><span class="lp-num">08</span><h3>Metadata Filtering</h3><p>Narrow searches with collections, tags and document details.</p></article>
            <article class="lp-card"><span class="lp-num">09</span><h3>Search History and Performance Analytics</h3><p>Review past questions and track search activity and response performance.</p></article>
            <article class="lp-card"><span class="lp-num">10</span><h3>Large Document Processing</h3><p>Long PDFs are split, indexed and embedded in the background so you can keep working.</p></article>
        </div>
    </div>
</section>

{{-- ============ How it works ============ --}}
<section class="lp-section" id="how-it-works" aria-labelledby="how-title">
    <div class="lp-container">
        <div class="lp-head">
            <h2 id="how-title">How it works</h2>
            <p>From upload to a cited answer in three steps.</p>
        </div>

        <ol class="lp-steps">
            <li class="lp-card"><span class="lp-step">1</span><h3>Upload your PDF documents</h3><p>Add PDFs to a workspace. Your files stay inside your workspace.</p></li>
            <li class="lp-card"><span class="lp-step">2</span><h3>DocuMind AI indexes the content</h3><p>Text is extracted, split into passages and embedded so it can be searched by meaning and by keyword.</p></li>
            <li class="lp-card"><span class="lp-step">3</span><h3>Ask and get source-backed answers</h3><p>Receive an answer with numbered citations you can open and verify in the original PDF.</p></li>
        </ol>
    </div>
</section>

{{-- ============ Use cases ============ --}}
<section class="lp-section lp-alt" id="use-cases" aria-labelledby="uses-title">
    <div class="lp-container">
        <div class="lp-head">
            <h2 id="uses-title">Made for people who work with documents</h2>
        </div>
        <div class="lp-uses">
            <div class="lp-card"><h3>Students and researchers</h3><p>Find what a paper actually says and cite it with confidence.</p></div>
            <div class="lp-card"><h3>Business teams</h3><p>Answer questions about policies, contracts and reports in seconds.</p></div>
            <div class="lp-card"><h3>Academic research</h3><p>Compare findings across papers and keep sources one click away.</p></div>
            <div class="lp-card"><h3>Knowledge management</h3><p>Turn a shared library of PDFs into a searchable team workspace.</p></div>
            <div class="lp-card"><h3>Professional document analysis</h3><p>Review long documents faster with summaries and cited answers.</p></div>
        </div>
    </div>
</section>

{{-- ============ Technology ============ --}}
<section class="lp-section" id="technology" aria-labelledby="tech-title">
    <div class="lp-container">
        <div class="lp-head">
            <h2 id="tech-title">Built on a modern, open stack</h2>
            <p>The technologies behind DocuMind AI.</p>
        </div>
        <ul class="lp-tech">
            <li><b>Laravel</b><small>Application framework</small></li>
            <li><b>PHP</b><small>Backend language</small></li>
            <li><b>Vue.js</b><small>Interface</small></li>
            <li><b>Vite</b><small>Frontend build</small></li>
            <li><b>PostgreSQL</b><small>Database</small></li>
            <li><b>pgvector</b><small>Vector search</small></li>
            <li><b>Gemini AI</b><small>Embeddings &amp; answers</small></li>
            <li><b>Ollama</b><small>Local AI development</small></li>
            <li><b>Docker</b><small>Containers</small></li>
            <li><b>Neon</b><small>Managed PostgreSQL</small></li>
            <li><b>Supabase Storage</b><small>File storage</small></li>
            <li><b>Render</b><small>Hosting</small></li>
            <li><b>Brevo</b><small>Transactional email</small></li>
        </ul>
    </div>
</section>

{{-- ============ FAQ ============ --}}
<section class="lp-section lp-alt" id="faq" aria-labelledby="faq-title">
    <div class="lp-container lp-narrow">
        <div class="lp-head">
            <h2 id="faq-title">Frequently asked questions</h2>
        </div>

        <div class="lp-faq">
            <details><summary>What does DocuMind AI do?</summary><p>It lets you upload PDF documents to a workspace and then search them, ask questions, summarize them and compare them. Answers are generated by AI and always point back to the passages they are based on.</p></details>
            <details><summary>Which document formats are supported?</summary><p>PDF files up to 10 MB each can be uploaded. Importing other formats such as DOCX or XLSX, and OCR for scanned documents, depends on an optional converter service. It is not currently enabled in the hosted version, so please use PDFs there.</p></details>
            <details><summary>How do AI-generated citations work?</summary><p>Each answer is written from the passages retrieved from your documents. Numbered citations link to those passages, and you can open the original PDF at the cited page with the supporting text highlighted where it can be matched. As with any AI, please verify important details against the source.</p></details>
            <details><summary>How does workspace collaboration work?</summary><p>Documents live in workspaces. Owners and admins can invite people by email as members or viewers, and access is limited to the people in a workspace.</p></details>
            <details><summary>Is my document data private?</summary><p>Documents are only available to members of your workspace. To answer questions, relevant passages are sent to Google's Gemini API, and hosting uses Render, Neon and Supabase. This hosted version is a demonstration, so please avoid uploading highly confidential material.</p></details>
            <details><summary>Can I search and compare documents?</summary><p>Yes. You can search across a workspace, ask follow-up questions in a conversation, and compare multiple documents side by side.</p></details>
        </div>
    </div>
</section>

{{-- ============ Feedback ============ --}}
<section class="lp-section" id="feedback" aria-labelledby="fb-heading">
    <div class="lp-container">
        <div class="lp-feedback">
            <div>
                <h2 id="fb-heading">Tell us what you think</h2>
                <p>DocuMind AI is still growing. Share your experience, report a bug or suggest a feature. It only takes a minute and you don't need an account.</p>
            </div>
            <button type="button" class="lp-btn lp-btn-primary lp-btn-lg" data-open-feedback>Give Feedback</button>
        </div>
    </div>
</section>

</main>

{{-- ============ Footer ============ --}}
<footer class="lp-footer">
    <div class="lp-container lp-foot-grid">
        <div class="lp-foot-brand">
            <a href="/" class="lp-brand" aria-label="DocuMind AI home">
                <img src="/images/documind-logo-256.png" width="36" height="36" alt="">
                <span>DocuMind AI</span>
            </a>
            <p>Source-backed answers from your own documents.</p>
        </div>
        <nav class="lp-foot-links" aria-label="Footer">
            <a href="#features">Features</a>
            <a href="https://github.com/gresapaci/AI-Powered-Document-Search-System" target="_blank" rel="noopener noreferrer">GitHub</a>
            <a href="#feedback">Feedback</a>
            <a href="/login">Sign In</a>
        </nav>
    </div>
    <div class="lp-container lp-copy">© {{ date('Y') }} DocuMind AI. All rights reserved.</div>
</footer>

</body>
</html>

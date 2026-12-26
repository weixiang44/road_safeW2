{{-- Scoped to the case page so existing Vite builds can use the new layout. --}}
<style>
.case-file {
    --navy: #13294b;
    --line: #e2e7ee;
    --muted: #50617a;
    display: grid;
    gap: 1rem;
    grid-template-columns: minmax(0, 1fr);
    container-type: inline-size;
}
.case-file .card-head { padding: .7rem 1rem; }
.case-file h2, .case-brief h3, .case-link, .case-meta {
    display: flex;
    align-items: center;
    gap: .55rem;
}
.case-file h2, .case-brief h3 { font-size: 1rem; font-weight: 600; color: var(--navy); }
.case-meta { flex-wrap: wrap; font-size: .875rem; color: var(--muted); }
.case-file :is(h2, h3, .case-link, .case-guide a) svg { width: 1.15rem; height: 1.15rem; flex: none; color: #275898; }
.case-file .case-link { display: inline-flex; font-weight: 600; color: #174aaf; font-size: .925rem; min-height: 2rem; }
.case-file .case-link:hover { text-decoration: underline; }
.case-overview form, .case-overview select { max-width: 100%; min-width: 0; }
.case-brief { padding: 1rem; display: grid; gap: 1.25rem; overflow-wrap: anywhere; }
.case-brief h3 { font-size: 1.1rem; }
.case-brief dl { display: grid; gap: .7rem 1rem; grid-template-columns: repeat(2, minmax(0,1fr)); margin: .9rem 0; }
.case-brief dt { font-size: .8rem; font-weight: 600; color: var(--muted); }
.case-brief dd { font-size: .95rem; }
.case-brief blockquote { white-space: pre-line; max-height: 10rem; overflow: auto; border-left: 3px solid #f2b705; background: #f6f8fc; padding: .6rem .85rem; margin-bottom: .4rem; }
.case-brief [data-point-map] { height: 100%; min-height: 13rem; max-height: 23rem; border-radius: .6rem; isolation: isolate; }
.case-guide { padding: .8rem 1rem 1rem; }
.case-guide .case-link { margin-left: auto; }
.case-guide ol, .case-sections { display: grid; gap: .9rem; grid-template-columns: minmax(0,1fr); }
.case-guide ol { gap: .55rem; margin-top: .65rem; }
.case-guide li a {
    display: grid;
    grid-template-columns: 1fr auto;
    align-items: center;
    height: 100%;
    padding: .65rem .75rem;
    border-radius: .55rem;
    border: 1px solid #d8e1ef;
    background: #f7f9fd;
    color: var(--navy);
}
.case-guide li a:hover, .case-guide li a:focus-visible { border-color: #2457b3; background: #edf4ff; }
.case-guide strong, .case-count { grid-column: 1/-1; }
.case-guide strong { margin-top: .45rem; font-size: .95rem; font-weight: 600; }
.case-count, .case-guide p { color: var(--muted); font-size: .85rem; }
.case-guide p { margin-top: .7rem; }
.case-number {
    display: inline-grid;
    place-items: center;
    width: 1.55rem;
    height: 1.55rem;
    color: white;
    background: var(--navy);
    border-radius: 50%;
    font: 600 .875rem/1 var(--font-sans, sans-serif);
}
.case-sections section, .case-guide { scroll-margin-top: 1rem; min-width: 0; }
.case-file :target { outline: 2px solid #2b61bd; outline-offset: 2px; }
.case-wide { grid-column: 1/-1; }
.case-file .table-wrap { max-height: 23rem; overflow: auto; }
.case-file .table-wrap th { position: sticky; top: 0; background: #f7f9fc; }
.case-file .field { min-width: 0; }
.case-file .field select { width: 100%; }
.case-events { overflow: auto; max-height: 19rem; padding: 0 1rem; }
.case-events li { display: grid; align-items: baseline; gap: .2rem .85rem; padding: .7rem 0; font-size: .9rem; overflow-wrap: anywhere; }
.case-events li + li { border-top: 1px solid var(--line); }
.case-events li span:first-child, .case-events li span:last-child { color: var(--muted); }
.case-events li span:first-child::before { content: ""; display: inline-block; width: .5rem; height: .5rem; border-radius: 50%; background: #3267b5; margin-right: .6rem; }
@container (min-width: 18rem) { .case-guide ol { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@container (min-width: 34rem) { .case-guide ol { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@container (min-width: 47rem) {
    .case-file .case-skip { display: none; }
    .case-brief { grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); }
    .case-events li { grid-template-columns: 11rem 1fr 1.5fr 1fr; }
}
@container (min-width: 61rem) {
    .case-guide ol { grid-template-columns: repeat(6, minmax(0, 1fr)); }
    .case-sections { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>

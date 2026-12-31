@once('bxk-own')
<style>
.bxk-bad { color: var(--color-error); font-size: .8125rem; }
.bx-pick { position: relative; width: fit-content; cursor: pointer; } .bx-pick input { position: absolute; inset: 0; opacity: 0; width: 100%; height: 100%; cursor: pointer; } .bx-pick span { display: inline-block; padding: .55rem .9rem; border: 1px solid var(--color-neutral); border-radius: var(--bx-small); font-size: .875rem; font-weight: 500; } .bx-pick:hover span { border-color: var(--color-primary); } .bx-pick:has(:focus-visible) span { outline: 2px solid var(--color-primary); outline-offset: 2px; }
.bxk-kinds { display: grid; gap: .6rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 14rem), 1fr)); border: 0; padding: 0; margin: 0; min-width: 0; } .bxk-kinds legend { font-size: .875rem; margin-bottom: .5rem; }
.bxk-kinds label { position: relative; padding: .75rem .9rem; border: 2px solid var(--color-neutral); border-radius: var(--bx-small); cursor: pointer; font-size: .925rem; background: var(--bx-in); transition: border-color .15s ease-out; } .bxk-kinds input { position: absolute; opacity: 0; } .bxk-kinds label:hover { border-color: color-mix(in srgb, var(--color-primary) 55%, var(--color-neutral)); } .bxk-kinds label:has(:checked) { border-color: var(--color-primary); font-weight: 600; } .bxk-kinds label:has(:focus-visible) { outline: 2px solid var(--color-primary); outline-offset: 2px; }
.bxk-away { position: absolute; inset-inline-start: -200vw; width: 1px; height: 1px; overflow: hidden; }
.bxk-code { font-size: 1.6rem; font-weight: 700; letter-spacing: .06em; direction: ltr; width: fit-content; }
.bxk-line { max-width: 46rem; padding: .8rem 1rem; border-radius: var(--bx-small); background: var(--bx-in); overflow-wrap: anywhere; } .bxk-line.is-me { border: 1px solid var(--color-neutral); background: none; } .bxk-line > p:first-child { margin-bottom: .3rem; }
.bxk-word { color: var(--color-muted); font-size: .9rem; } .bxk-line img { max-width: min(100%, 22rem); max-height: 16rem; border-radius: var(--bx-small); margin-top: .5rem; }
.bxk-copy { display: flex; gap: .6rem; align-items: center; min-width: 0; } .bxk-copy code { flex: 1; min-width: 0; overflow-x: auto; white-space: nowrap; direction: ltr; text-align: left; font-size: .85rem; }
</style>
@endonce

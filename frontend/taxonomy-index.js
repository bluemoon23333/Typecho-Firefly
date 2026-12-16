const byCount = (first,second) => second.count-first.count;

export function sortTaxonomies() {
  const targets = document.querySelectorAll('[data-sidebar-sort],[data-taxonomy-sort]');
  if (!targets.length) return;
  const collator = new Intl.Collator(document.documentElement.lang);
  for (const target of targets) {
    const index = target.dataset.taxonomySort;
    const categories = (index || target.dataset.widget)==='categories';
    const groups = index ? [target] : [...target.querySelectorAll('.category-widget-list,.taxonomy-tags')];
    const sizes = groups.map(list=>list.childElementCount);
    const links = groups.flatMap(list=>[...list.children]);
    const terms = links.map(link => {
      const name = index ? link.querySelector(categories ? '.taxonomy-term strong' : ':scope > span').textContent.trim()
        : categories ? link.querySelector('.category-widget-name').textContent : link.title;
      const count = categories || index ? parseInt(link.querySelector('small').textContent,10) : 0;
      return {link,name,key:name.toLowerCase(),count};
    });
    terms.sort((a,b) => (categories && byCount(a,b)) || collator.compare(a.key,b.key));

    // Keep the server-rendered nodes in place when the browser agrees with the order.
    if (terms.some((term,i)=>term.link!==links[i])) {
      let offset = 0;
      groups.forEach((list,i) => {
        for (let j=0;j<sizes[i];j++) list.append(terms[offset++].link);
      });
    }
    if (index==='tags') updateRanking(target,terms);
  }
}

function updateRanking(list,terms) {
  // The initial ten rows can be different when a tie crosses the cutoff.
  const rows = list.nextElementSibling.querySelectorAll('ol a');
  terms.sort(byCount);
  const maximum = terms[0].count;
  rows.forEach((row,index) => {
    const term = terms[index];
    row.href = term.link.href;
    row.querySelector('.taxonomy-ranking-label > span').textContent = '#'+term.name;
    row.querySelector('small span').textContent = term.count;
    row.querySelector('.taxonomy-ranking-track span').style.width = 100*term.count/maximum+'%';
  });
}

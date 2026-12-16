export function centerCategory(scroll, item, behavior = 'instant') {
  const bounds = item.getBoundingClientRect();
  const inStrip = scroll.contains(item);
  const origin = inStrip ? scroll : item.closest('.category-bar');
  // Fixed links use their position in the bar. A scrolling pill uses its position on the track.
  const center = (bounds.left + bounds.right) / 2 - origin.getBoundingClientRect().left;
  const left = (inStrip ? scroll.scrollLeft : 0) + center - scroll.clientWidth / 2;
  scroll.scrollTo({left,behavior});
}

export function categoryFeedback() {
  let pending;

  function clear(owner = pending?.owner, {restoreScroll = true} = {}) {
    if (!pending || pending.owner !== owner) return;
    pending.link.removeAttribute('data-category-pending');
    if (restoreScroll) pending.scroll.scrollLeft = pending.left;
    pending = undefined;
  }

  return {
    show(link, owner) {
      if (pending && pending.owner === owner && pending.link === link) return;
      clear();
      const scroll = link?.closest('.category-bar')?.querySelector('.category-scroll');
      if (!scroll) return;
      pending = {owner,link,scroll,left:scroll.scrollLeft};
      link.setAttribute('data-category-pending','');
      centerCategory(scroll,link);
    },
    clear,
  };
}

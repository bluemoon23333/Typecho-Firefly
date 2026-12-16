export function filterFriends(section,scope) {
  const controls = section.querySelector('.friends-filter');
  if (!controls) return;
  const input = controls.querySelector('input');
  const buttons = [...controls.querySelectorAll('[data-friend-tag]')];
  const empty = section.querySelector('[data-empty]');
  let selected = '';
  const cards = [...section.querySelectorAll('.friend-card')].map(el => ({
    el,
    name: el.querySelector('.friend-content strong').textContent.toLowerCase(),
    description: el.querySelector('.friend-description').textContent.toLowerCase(),
    address: el.getAttribute('href').toLowerCase(),
    tags: JSON.parse(el.dataset.tags),
  }));
  function apply() {
    let count = 0;
    const query = input.value.trim().toLowerCase();
    for (const { el, name, description, address, tags } of cards) {
      const matchesText = name.includes(query) || description.includes(query) || address.includes(query) || tags.some(tag => tag.toLowerCase().includes(query));
      el.hidden = !matchesText || (selected !== '' && !tags.includes(selected));
      if (!el.hidden) count++;
    }
    empty.hidden = count !== 0;
  }
  controls.hidden = false;
  apply();
  scope.listen(input,'input',apply);
  for (const button of buttons) {
    scope.listen(button,'click',()=>{
      selected = button.dataset.friendTag;
      for (const option of buttons) option.setAttribute('aria-pressed',String(option===button));
      apply();
    });
  }
}

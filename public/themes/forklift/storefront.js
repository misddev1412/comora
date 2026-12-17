const paths={
    'arrow-up':'M12 19V5m-6 6 6-6 6 6',
mail:'M2 5h20v14H2ZM2 5l10 8L22 5',
card:'M2 5h20v14H2ZM2 10h20M6 15h4',
pin:'M20 10c0 5-8 12-8 12s-8-7-8-12a8 8 0 1 1 16 0ZM15 10a3 3 0 1 1-6 0 3 3 0 1 1 6 0',
document:'M5 2h9l5 5v15H5ZM14 2v6h5M9 12h6m-6 4h6',
office:'M3 22h18M5 22V3h10v19m0-14h5v14M9 7h2m-2 4h2m-2 4h2m-2 7v-3h2v3',

visitors:'M16 21v-2a6 6 0 0 0-6-6H8a6 6 0 0 0-6 6v2M13 6a4 4 0 1 1-8 0 4 4 0 1 1 8 0M17 3q6 3 0 7M18 14q4 1 4 7',
eye:'M2 12Q12-4 22 12 12 28 2 12ZM15 12a3 3 0 1 1-6 0 3 3 0 1 1 6 0',
chart:'M3 3v18h18M7 16v-4m6 4V8m6 8V4',
spark:'M11 3Q12 12 20 13 12 14 11 22 10 14 2 13 10 12 11 3ZM19 2v6m-3-3h6',
bolt:'M13 2 4 14h7l-1 8 10-13h-8Z',
star:'M12 2l3 6.5 7 1-5 5 1.2 7-6.2-3.4-6.2 3.4 1.2-7-5-5 7-1Z',
menu:'M3 5h18M3 12h18M3 19h18',cart:'M2 3h3l3 13h11l3-10H6M10 20a1 1 0 1 1-2 0 1 1 0 1 1 2 0M20 20a1 1 0 1 1-2 0 1 1 0 1 1 2 0',phone:'M5 2h3l2 6-3 2q2 5 7 7l2-3 6 2v3q0 4-6 2Q5 18 2 7q-1-5 3-5Z',search:'M18 10a8 8 0 1 1-16 0 8 8 0 1 1 16 0M16 16l6 6',arrow:'M3 12h18m-7-7 7 7-7 7',box:'M2 7l10-5 10 5v10l-10 5-10-5ZM2 7l10 5 10-5M12 12v10M7 4.5l10 5',tool:'M14 4a6 6 0 0 0-2 6L3 19a2 2 0 0 0 3 3l9-9a6 6 0 0 0 7-8l-4 4-3-1-1-3 3-3Z',gear:'M9 2h6l.5 3 2 1 3-.5 2 5-2.5 2v1l2 2-3 5-3-1-1 .5-1 3H9l-1-3-2-1-2 .5-2-5 2-2v-2l-2-2 3-5 3 1L9 2ZM16 12a4 4 0 1 1-8 0 4 4 0 1 1 8 0',lift:'M2 16v-6h7L7 3h6l3 9v4M18 3v16h5M7 18a2 2 0 1 1-4 0 2 2 0 1 1 4 0M16 18a3 3 0 1 1-6 0 3 3 0 1 1 6 0M7 18h3M9 10h6',shield:'M12 2 3 6v6q0 6 9 10 9-4 9-10V6ZM8 12l3 3 5-6'}
const icon=k=>'<svg aria-hidden="true" viewBox="0 0 24 24"><path d="'+paths[k]+'"/></svg>'
document.querySelectorAll('[data-i]').forEach(el => el.insertAdjacentHTML('afterbegin', icon(el.dataset.i)))

const $ = selector => document.querySelector(selector)
const backToTop = $('[data-back-to-top]')
const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)')

function updateBackToTop() {
    backToTop.hidden = window.scrollY < 360
}

backToTop.addEventListener('click', () => {
    $('.store-brand').focus({preventScroll: true})
    window.scrollTo({top: 0, behavior: reducedMotion.matches ? 'instant' : 'smooth'})
})
window.addEventListener('scroll', updateBackToTop, {passive: true})
window.addEventListener('pageshow', updateBackToTop)
updateBackToTop()

const dialog = $('#panel').closest('dialog')
const themeAsset = name => document.body.dataset.themeAssets + '/' + name
const cartUrl = document.body.dataset.cartUrl
const csrf = $('meta[name="csrf-token"]').content
const contacts = () => $('#salesList').innerHTML
const primaryPhone = () => {
    const link = $('#salesList a')
    return [escapeHtml(link?.getAttribute('href')), escapeHtml(link?.querySelector('[data-item-text="number"]')?.textContent)]
}
const money = value => value.toLocaleString('vi-VN') + ' ₫'

function openPanel(title, html, drawer = false) {
    toggleSales(false)
    dialog.classList.toggle('drawer', drawer)
    $('#panel').innerHTML = '<h2>' + escapeHtml(title) + '</h2>' + html
    if (!dialog.open) dialog.showModal()
    dialog.scrollTop = 0
}

function consult(title) {
    openPanel(title, '<p>Gọi trực tiếp cho đội ngũ MGA để được tư vấn và báo giá.</p><div class=phones>' + contacts() + '</div>', true)
}

document.addEventListener('click', event => {
    const button = event.target.closest('button[data-service-action]')
    if (!button) return
    if (button.dataset.serviceAction === 'directory') directory()
    if (button.dataset.serviceAction === 'consult') consult(button.querySelector('[data-item-text="title"]').textContent)
})

function escapeHtml(value) {
    const element = document.createElement('span')
    element.textContent = value ?? ''
    return element.innerHTML.replaceAll('"', '&quot;').replaceAll("'", '&#39;')
}
function newsTab(index, button) {
    const tabs = button.closest('.newstabs')
    const stories = tabs.parentElement.querySelector('.stories')
    Array.from(tabs.children).forEach((tab, position) => tab.setAttribute('aria-pressed', String(position === index)))
    stories.classList.toggle('focusStory', index !== 0)
    Array.from(stories.children).forEach((story, position) => { story.hidden = index !== 0 && index !== position + 1 })
}
const salesToggle=$('.salesMenu .hot'),salesList=$('#salesList')
function toggleSales(active){
 salesToggle.setAttribute('aria-expanded',String(active))
 salesList.inert=!active
}
salesToggle.onclick=()=>toggleSales(salesList.inert)
document.addEventListener('click',e=>{if(!e.target.closest('.salesMenu')||e.target.closest('#salesList a'))toggleSales(false)})
document.addEventListener('focusin',e=>{if(!e.target.closest('.salesMenu'))toggleSales(false)})
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!salesList.inert){toggleSales(false);salesToggle.focus()}})
function closeOnBackdrop(event) {
    const panel = event.currentTarget
    if (event.target !== panel) return
    const {left, right, top, bottom} = panel.getBoundingClientRect()
    if (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom) {
        panel.close()
    }
}
dialog.addEventListener('click', closeOnBackdrop)

function initReviews(section){
 const get=selector=>section.querySelector(selector)
 const box=get('.reviewBox'),track=get('.reviewTrack'),pause=get('.pauseSlide'),pages=get('.pages')
 const previous=get('.previous'),next=get('.next')
 let active=0,timer,paused=Boolean($('[data-home-sections]')) || matchMedia('(prefers-reduced-motion: reduce)').matches,start=null
 let slides=[],dots=[]
 function refreshSlides(index){
  slides=[...track.children]
  dots=slides.map((el,i)=>{
   const btn=document.createElement('button')
   btn.setAttribute('aria-label','Xem nhận xét '+(i+1))
   btn.onclick=()=>show(i)
   return btn
  })
  pages.replaceChildren(...dots)
  previous.disabled=next.disabled=pause.disabled=slides.length<2
  show(Math.min(index, Math.max(0, slides.length-1)))
 }
 function show(i){
  clearTimeout(timer)
  if(!slides.length)return
  active=(i+slides.length)%slides.length
  track.style.transform='translateX(-'+active*100+'%)'
  dots.forEach((dot,j)=>{
   dot.setAttribute('aria-current',String(j===active))
   slides[j].setAttribute('aria-hidden',String(j!==active))
  })
  if(slides.length>1&&!paused&&!document.hidden) timer=setTimeout(()=>show(active+1),7000)
 }
 function playback(){
  pause.textContent=paused?'▶':'Ⅱ'
  pause.setAttribute('aria-label',paused?'Phát tự động':'Tạm dừng')
  show(active)
 }
 pause.onclick=()=>{paused=!paused;playback()}
 previous.onclick=()=>show(active-1)
 next.onclick=()=>show(active+1)
 box.onkeydown=e=>{if(['ArrowLeft','ArrowRight'].includes(e.key)){e.preventDefault();show(active+(e.key==='ArrowLeft'?-1:1))}}
 box.addEventListener('touchstart',e=>{start=e.touches[0];clearTimeout(timer)},{passive:true})
 box.addEventListener('touchend',e=>{
  if(!start)return
  const dx=start.clientX-e.changedTouches[0].clientX,dy=start.clientY-e.changedTouches[0].clientY
  show(active+(Math.abs(dx)>42&&Math.abs(dx)>Math.abs(dy)?Math.sign(dx):0));start=null
 },{passive:true})
 box.ontouchcancel=()=>show(active)
 refreshSlides(0)
 playback()
 return {refresh:refreshSlides,onVisibility:()=>show(active)}
}
function setupFilmCard(section){
 const get=selector=>section.querySelector(selector)
 const clipList=get('[data-video-items]'),dotList=get('.filmDots')
 const clipValue=(clip,key)=>clip.querySelector(`[data-video-field="${key}"]`).textContent.trim()
 const stage=get('.filmStage'),card=get('.filmCard'),info=get('.filmInfo')
 let current=0,start,timer,playing=false
 const toggle=get('.filmPause')
 const previous=get('.filmPrev'),next=get('.filmNext')
 let clips=[],dots=[]
 let paused=Boolean($('[data-home-sections]')) || matchMedia('(prefers-reduced-motion: reduce)').matches
 function schedule(){
  clearTimeout(timer)
  toggle.textContent=paused?'▶':'Ⅱ'
  toggle.setAttribute('aria-label',paused?'Tự động chuyển slide':'Tạm dừng chuyển slide')
  info.setAttribute('aria-live',paused?'polite':'off')
  if(clips.length>1&&!paused&&!playing&&!document.hidden)timer=setTimeout(()=>select(current+1),7000)
 }
 toggle.onclick=()=>{paused=!paused;schedule()}
 function refreshClips(index){
  clips=[...clipList.children]
  dots=clips.map((_,i)=>{
   const dot=document.createElement('button')
   dot.onclick=()=>select(i)
   return dot
  })
  dotList.replaceChildren(...dots)
  previous.disabled=next.disabled=toggle.disabled=clips.length<2
  select(Math.min(index, Math.max(0, clips.length-1)))
 }
 function select(i){
  if(!clips.length){
   stage.replaceChildren()
   schedule()
   return
  }
  current=(i+clips.length)%clips.length
  const clip=clips[current]
  const title=clipValue(clip,'title'),description=clipValue(clip,'description'),cover=clipValue(clip,'cover')
  info.querySelector('h3').textContent=title
  info.querySelector('p').textContent=description
  playing=false; schedule()
  dots.forEach((el,k)=>{
   el.setAttribute('aria-current',String(k===current))
   el.setAttribute('aria-label','Chọn video '+clipValue(clips[k],'title'))
  })
  stage.innerHTML=`<button class="filmCover" aria-label="Phát video: ${escapeHtml(title)}"><img src="${escapeHtml(cover)}" alt=""><span><svg viewBox="0 0 24 24"><path d="M6 3L21 12L6 21Z"/></svg></span></button>`
  stage.querySelector('button').onclick=()=>{
   playing=true; schedule()
   stage.innerHTML='<video controls playsinline autoplay src="'+escapeHtml(clipValue(clip,'source'))+'"></video>'
   stage.firstElementChild.onended=()=>{playing=false;schedule()}
   stage.firstElementChild.focus()
  }
  if(!matchMedia('(prefers-reduced-motion: reduce)').matches){
   for(const node of [stage,info])node.animate([{opacity:.4,transform:'translateX(12px)'},{opacity:1,transform:'translateX(0)'}],{duration:280,easing:'ease-out'})
  }
 }
 previous.onclick=()=>select(current-1)
 next.onclick=()=>select(current+1)
 card.addEventListener('keydown',e=>{
  if(e.target.tagName==='VIDEO')return
  if(e.key==='ArrowRight'||e.key==='ArrowLeft'){e.preventDefault();select(current+(e.key==='ArrowRight'?1:-1))}
 })
 card.addEventListener('touchstart',e=>{start=e.target.closest('video,iframe')?null:e.touches[0]},{passive:true})
 card.addEventListener('touchend',e=>{
  if(!start)return
  const dx=start.clientX-e.changedTouches[0].clientX,dy=start.clientY-e.changedTouches[0].clientY
  if(Math.abs(dx)>45&&Math.abs(dx)>Math.abs(dy))select(current+Math.sign(dx))
  start=null
 },{passive:true})
 refreshClips(0)
 return {refresh:refreshClips,onVisibility:schedule}
}

const search = $('.top input[type=search]')
const catalogScript = $('#forklift-products')
const products = catalogScript ? JSON.parse(catalogScript.textContent) : []
const categories = ['Tất cả', 'Động cơ', 'Thủy lực', 'Điện xe nâng', 'Truyền động', 'Bảo trì', 'Phụ kiện & lái']
const normalize = value => value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/[^a-z0-9]/g, '')
let cartBusy = false

async function request(url, options = {}) {
    const response = await fetch(url, {
        ...options,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...options.headers },
    })
    if (!response.ok) {
        const error = await response.json().catch(() => ({}))
        throw new Error(Object.values(error.errors ?? {}).flat()[0] || 'Không thể xử lý yêu cầu. Vui lòng thử lại.')
    }
    return response.status === 204 ? null : response.json()
}

function productImage(part) {
    if (part.image) return `<img src="${escapeHtml(part.image)}" alt="${escapeHtml(part.name)}">`
    return `<img src="${escapeHtml(document.body.dataset.productFallback)}" alt="" class="product-image-fallback"><span class="product-image-caption">Ảnh minh họa</span>`
}

function detail(id) {
    const part = products.find(product => product.id === id)
    if (!part) return
    const image = productImage(part)
    const [phoneUrl, phoneLabel] = primaryPhone()
    openPanel(part.name, `${image}<small>${escapeHtml(part.category)}</small>
        <strong class="detailPrice">${!part.add ? 'Giá theo biến thể' : part.price === null ? 'Giá liên hệ' : escapeHtml(part.priceLabel)}</strong>
        ${part.availabilityLabel ? `<p>${escapeHtml(part.availabilityLabel)}</p>` : ''}
        <p>Chuẩn bị mã phụ tùng hoặc ảnh tem xe để MGA kiểm tra độ tương thích.</p>
        <div class="flex">
            ${part.add ? `<form method="post" action="${escapeHtml(part.add)}" data-cart-add>
                <input type="hidden" name="_token" value="${escapeHtml(csrf)}">
                <button class="cta">${part.price === null ? 'Thêm vào danh sách báo giá' : 'Thêm vào giỏ'}</button>
            </form>` : `<a class="cta" href="${escapeHtml(part.url)}">Chọn biến thể</a>`}
            ${phoneUrl ? `<a href="${phoneUrl}">Gọi ${phoneLabel}</a>` : ''}
            <a href="${escapeHtml(part.url)}">Xem sản phẩm tại MGA ↗</a>
        </div>`)
}

async function basket() {
    try {
        const cart = await request(cartUrl)
        $('#dockCount').textContent = $('#count').textContent = cart.count
        const entries = cart.items.map(item => `<div class="entry">
            <a href="${escapeHtml(item.url)}">${escapeHtml(item.variant ? item.name + ' · ' + item.variant : item.name)} · ${item.price === null ? 'Liên hệ' : money(item.price)}${item.stock_label ? `<br><small>${escapeHtml(item.stock_label)}</small>` : ''}</a>
            <button aria-label="Giảm" data-cart-update="${escapeHtml(item.update)}" data-quantity="${item.quantity - 1}">−</button>
            ${item.quantity}
            <button aria-label="Tăng" data-cart-update="${escapeHtml(item.update)}" data-quantity="${Math.min(99, item.quantity + 1)}">＋</button>
        </div>`).join('')
        const [phoneUrl, phoneLabel] = primaryPhone()
        const summary = entries ? `${entries}<p>Tạm tính cho sản phẩm có giá · ${money(cart.total)}</p>
            <p>Gửi danh sách để MGA xác nhận giá và đặt hàng.</p>
            <div class="flex">${phoneUrl ? `<a href="${phoneUrl}" class="cta">Gọi MGA · ${phoneLabel}</a>` : ''}
            <a href="${escapeHtml(cartUrl)}#yeu-cau">Gửi yêu cầu báo giá ↗</a></div>`
            : '<p>Giỏ hàng đang trống.</p><button class=cta onclick="showAll()">Xem phụ tùng</button>'
        openPanel('Giỏ hàng & báo giá', summary, true)
    } catch (error) {
        openPanel('Giỏ hàng & báo giá', '<p>' + escapeHtml(error.message) + '</p>', true)
    }
}

async function changeCart(url, options, control) {
    if (cartBusy) return
    cartBusy = true
    control.disabled = true
    try {
        await request(url, options)
        await basket()
    } catch (error) {
        openPanel('Giỏ hàng & báo giá', '<p>' + escapeHtml(error.message) + '</p>', true)
    } finally {
        cartBusy = false
        control.disabled = false
    }
}

dialog.addEventListener('submit', event => {
    const form = event.target.closest('[data-cart-add]')
    if (!form) return
    event.preventDefault()
    changeCart(form.action, { method: 'POST' }, event.submitter)
})

dialog.addEventListener('click', event => {
    const control = event.target.closest('[data-cart-update]')
    if (!control) return
    changeCart(control.dataset.cartUpdate, {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ quantity: Number(control.dataset.quantity) }),
    }, control)
})

function card(part) {
    const image = productImage(part)
    const price = part.price === null ? `<span data-product-price>${escapeHtml(part.priceLabel)}</span>` : `<strong data-product-price>${escapeHtml(part.priceLabel)}</strong>`
    const edit = $('[data-home-sections]') ? ` data-home-record="products" data-record-id="${escapeHtml(part.recordId)}"` : ''
    const actions = edit ? '' : `<div class="product-card-actions"><a href="${escapeHtml(part.url)}">Chi tiết</a>
        <button type="button" data-product-quick-view aria-haspopup="dialog">Xem nhanh</button></div>`
    return `<article${edit ? '' : ` data-product-actions data-product-sku="${escapeHtml(part.sku)}"`}><a class="part-link" href="${escapeHtml(part.url)}" data-product-link data-part="${escapeHtml(part.id)}"${edit}>
        ${image}<div><small data-product-category>${escapeHtml(part.category)}</small><h3>${escapeHtml(part.name)}</h3>${part.availabilityLabel ? `<small data-product-availability>${escapeHtml(part.availabilityLabel)}</small>` : ''}</div>
        <span class="line ${part.price === null ? 'quote' : 'priced'}">${price}${icon('arrow')}</span>
    </a>${actions}</article>`
}

const catalogSelector = '[data-home-section="catalog"], [data-home-section^="catalog--"]'
const catalogControllers = new WeakMap()

function primaryCatalog() {
    return [...document.querySelectorAll(catalogSelector)]
        .find(section => !section.closest('[hidden]') && section.querySelector('[data-catalog-browse]'))
}

function catalogFor(section) {
    if (!section) return null
    if (catalogControllers.has(section)) return catalogControllers.get(section)

    const parts = section
    const tabs = section.querySelector('[data-home-element="tabs"]')
    const grid = section.querySelector('[data-home-element="grid"]')
    const browse = parts.querySelector('[data-catalog-expand]')
    const browseLabel = browse?.querySelector('span')
    const collapsedLabel = browseLabel?.textContent
    let category = 0
    let query = ''
    let limit = 8

    function matchingProducts() {
        const term = normalize(query)
        return products.filter(part => (!category || part.group === category)
            && normalize(part.name + part.category + part.search).includes(term))
    }

    function render() {
        const list = matchingProducts()
        tabs.innerHTML = categories.map((name, index) =>
            `<button type="button" class="${index === category ? 'active' : ''}" onclick="selectCat(${index}, this)">${name}</button>`).join('')
        grid.innerHTML = list.slice(0, limit).map(card).join('')
            || `<div style="grid-column:1/-1"><p>Chưa tìm thấy mã này trong danh sách mẫu.</p><button class=cta onclick="consult('Tìm phụ tùng')">Nhờ MGA tra mã</button></div>`
        if (browseLabel) browseLabel.textContent = limit === 8 ? collapsedLabel : 'Thu gọn'
    }

    function filter(index, term, count) {
        category = index
        query = term
        limit = count
        render()
    }

    browse?.addEventListener('click', event => {
        event.preventDefault()
        if (section === primaryCatalog()?.querySelector('[data-catalog-browse]')) search.value = ''
        filter(0, '', limit === 8 ? Infinity : 8)
        parts.scrollIntoView()
    })
    const controller = {parts, filter, matchingProducts}
    catalogControllers.set(section, controller)
    render()
    return controller
}

function selectCat(index, element) {
    if (dialog.open) dialog.close()
    const section = element.closest('[data-catalog-browse]')
    if (section === primaryCatalog()?.querySelector('[data-catalog-browse]')) search.value = ''
    const catalog = catalogFor(section)
    if (!catalog) return
    catalog.filter(index, '', index ? Infinity : 8)
    catalog.parts.scrollIntoView()
}

function showAll() {
    const section = primaryCatalog()
    if (!section) {
        window.location.assign(search.form.action)
        return
    }
    if (dialog.open) dialog.close()
    search.value = ''
    const catalog = catalogFor(section.querySelector('[data-catalog-browse]'))
    catalog.filter(0, '', Infinity)
    catalog.parts.scrollIntoView()
}

function directory() {
    if (mobileViewport.matches) openMobileNavigation()
    const sidebarLink = $('.directory-sidebar-link')
    if (sidebarLink?.offsetWidth) {
        const sidebar = $(sidebarLink.hash)
        if (sidebar) {
            const sidebarDetails = sidebar.querySelector('details')
            sidebarDetails.open = true
            sidebarDetails.querySelector('summary').focus()
            sidebar.scrollIntoView({block: 'start'})
            return
        }
    }
    directoryMenu.open = true
    directoryMenu.querySelector('summary').focus()
    directoryMenu.scrollIntoView({block: 'nearest'})
}

const directoryMenu = $('[data-directory]')
const navigation = directoryMenu.closest('nav')
const navigationContainer = navigation.parentElement
const mobileNavigation = $('#mobile-navigation')
const mobileToggle = $('[data-mobile-menu-open]')
const mobileViewport = matchMedia('(max-width: 960px)')

function openMobileNavigation() {
    if (mobileNavigation.open) return
    mobileNavigation.showModal()
    mobileToggle.setAttribute('aria-expanded', 'true')
}

function placeNavigation() {
    if (mobileNavigation.open) mobileNavigation.close()
    directoryMenu.open = false
    const destination = mobileViewport.matches ? mobileNavigation : navigationContainer
    destination.append(navigation)
    mobileToggle.hidden = !mobileViewport.matches
}

placeNavigation()
mobileViewport.addEventListener('change', placeNavigation)
mobileToggle.addEventListener('click', openMobileNavigation)
mobileNavigation.querySelector('[data-mobile-menu-close]').addEventListener('click', () => mobileNavigation.close())
mobileNavigation.addEventListener('click', closeOnBackdrop)
mobileNavigation.addEventListener('close', () => {
    mobileToggle.setAttribute('aria-expanded', 'false')
    directoryMenu.open = false
})
navigation.addEventListener('click', event => {
    if (mobileNavigation.open && event.target.closest('a[href]') && !event.defaultPrevented) {
        mobileNavigation.close()
    }
})

document.addEventListener('click', event => {
    if (!directoryMenu.contains(event.target) && !event.target.closest('[data-service-action="directory"]')) {
        directoryMenu.open = false
    }
})
directoryMenu.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || !directoryMenu.open || mobileNavigation.open) return
    directoryMenu.open = false
    directoryMenu.querySelector('summary').focus()
})

if (catalogScript) {
    document.addEventListener('click', event => {
        const link = event.target.closest('a[data-part]')
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
        event.preventDefault()
        detail(link.dataset.part)
    })
    document.querySelectorAll('[data-catalog-browse]').forEach(catalogFor)
    document.addEventListener('home-items-change', event => {
        event.target.querySelectorAll('[data-catalog-browse]').forEach(catalogFor)
        event.target.querySelectorAll('[data-catalog-item] [data-i]:empty').forEach(el => {
            el.insertAdjacentHTML('afterbegin', icon(el.dataset.i))
        })
    })
    search.addEventListener('input', () => {
        catalogFor(primaryCatalog()?.querySelector('[data-catalog-browse]'))?.filter(0, search.value, Infinity)
    })
    search.form.addEventListener('submit', event => {
        const catalog = catalogFor(primaryCatalog()?.querySelector('[data-catalog-browse]'))
        // Results outside the homepage selection are available on the full catalog.
        if (!catalog || products.length >= 72 || !catalog.matchingProducts().length) return
        event.preventDefault()
        search.blur()
        catalog.parts.scrollIntoView()
    })

    document.querySelectorAll('main .row h2:not([data-catalog-heading])').forEach(title => {
        if (!title.querySelector('.sectionName')) {
            const label = document.createElement('span')
            label.className = 'sectionName'
            label.append(...title.childNodes)
            title.append(label)
        }
        title.insertAdjacentHTML('afterbegin', '<i>' + icon('document') + '</i>')
        title.insertAdjacentHTML('afterend', '<span class="rule"></span>')
    })
}

const carouselSections = '.voices[data-home-section], .videos[data-home-section]'
const carousels = new WeakMap()
function carouselFor(section) {
    if (!carousels.has(section)) {
        carousels.set(section, section.matches('.voices') ? initReviews(section) : setupFilmCard(section))
    }
    return carousels.get(section)
}
document.querySelectorAll(carouselSections).forEach(carouselFor)
document.addEventListener('home-items-change', event => {
    if (event.target.matches(carouselSections)) carouselFor(event.target).refresh(event.detail.index)
    if (event.target.matches('.services')) {
        event.target.querySelectorAll('[data-i]:empty').forEach(el => el.insertAdjacentHTML('afterbegin', icon(el.dataset.i)))
    }
})
document.addEventListener('visibilitychange', () => {
    document.querySelectorAll(carouselSections).forEach(section => carouselFor(section).onVisibility())
})

const inquiries = document.querySelectorAll('[data-home-element="inquiry"]')
for (const inquiry of inquiries) {
    const feedback = inquiry.querySelector('output')
    function composeInquiry() {
        const fields = inquiry.elements
        fields.phone.setCustomValidity(/^\d{9,15}$/.test(fields.phone.value.replace(/\D/g, '')) ? '' : 'Vui lòng nhập số điện thoại gồm 9 đến 15 chữ số.')
        fields.message.setCustomValidity(fields.message.value.trim() ? '' : 'Vui lòng nhập nội dung cần tư vấn.')
        if (!inquiry.reportValidity()) return null
        return [
            'Kính gửi MGA,',
            'Họ tên: ' + fields.customer_name.value.trim(),
            'Điện thoại: ' + fields.phone.value.trim(),
            fields.address.value.trim() ? 'Địa chỉ: ' + fields.address.value.trim() : '',
            'Nhu cầu: ' + fields.topic.selectedOptions[0].textContent,
            '',
            fields.message.value.trim(),
        ].join('\n')
    }
    inquiry.addEventListener('input', () => {
        feedback.textContent = ''
        inquiry.elements.phone.setCustomValidity('')
        inquiry.elements.message.setCustomValidity('')
    })
    inquiry.addEventListener('submit', event => {
        event.preventDefault()
        const draft = composeInquiry()
        if (!draft) return
        const data = new FormData(inquiry)
        openPanel('Liên hệ MGA', '<p class="requestSummary">' + escapeHtml(draft)
            + '</p><p>Chọn nhân viên để gọi. Thông tin bên trên chưa được gửi.</p><div class="phones">'
            + contacts() + '</div><button class="cta" id="send-inquiry">Gửi yêu cầu tư vấn</button><p id="inquiry-error" role="alert"></p>', true)

        $('#send-inquiry').onclick = async event => {
            const button = event.currentTarget
            button.disabled = true
            try {
                const submitted = await request(inquiry.action, { method: 'POST', body: data })
                inquiry.reset()
                feedback.textContent = 'Đã nhận yêu cầu. Mã tham chiếu: ' + submitted.reference
                openPanel('Liên hệ MGA', '<p>' + escapeHtml(feedback.textContent) + '</p><div class="phones">' + contacts() + '</div>', true)
                for (const form of inquiries) form.elements.reference.value = submitted.next_reference
            } catch (error) {
                const errorMessage = $('#inquiry-error') ?? feedback
                errorMessage.textContent = error.message
            } finally {
                button.disabled = false
            }
        }
    })
    inquiry.querySelector('[data-home-element="copyNote"]').onclick = async () => {
        const draft = composeInquiry()
        if (!draft) return
        try {
            await navigator.clipboard.writeText(draft)
            feedback.textContent = 'Đã sao chép yêu cầu. Bạn có thể dán vào email hoặc tin nhắn.'
        } catch {
            feedback.textContent = draft
        }
    }
}

import QRCode from 'qrcode';

function loadImage(source) {
  if (!source) return Promise.resolve(null);
  return new Promise(resolve=>{
    const image = new Image();
    if (new URL(source,document.baseURI).origin!==location.origin) image.crossOrigin = 'anonymous';
    let timer;
    function finish(result) {
      clearTimeout(timer);
      image.onload = image.onerror = null;
      if (!result) image.removeAttribute('src');
      resolve(result);
    }
    image.onload = ()=>finish(image.naturalWidth ? image : null);
    image.onerror = ()=>finish(null);
    timer = setTimeout(()=>finish(null),2500);
    image.src = source;
  });
}

function crop(ctx,image,x,y,width,height) {
  const factor = Math.max(width/image.naturalWidth,height/image.naturalHeight);
  const sourceWidth = width/factor;
  const sourceHeight = height/factor;
  ctx.drawImage(image,(image.naturalWidth-sourceWidth)/2,(image.naturalHeight-sourceHeight)/2,sourceWidth,sourceHeight,x,y,width,height);
}

const segmenter = typeof Intl.Segmenter==='function' ? new Intl.Segmenter(undefined,{granularity:'grapheme'}) : null;
const letters = value=>segmenter ? Array.from(segmenter.segment(value),part=>part.segment) : Array.from(value);

function lines(ctx,value,width) {
  const characters = letters(value).slice(0,1200);
  const result = [];
  let line = '';
  for (const unit of characters) {
    if (line && ctx.measureText(line+unit).width>=width) {
      result.push(line);
      line = '';
    }
    line += unit;
  }
  if (line) result.push(line);
  return result;
}

function fitText(ctx,text,width) {
  if (ctx.measureText(text).width<=width) return text;
  const fitted = letters(text);
  while (fitted.length && ctx.measureText(fitted.join('')+'...').width>width) fitted.pop();
  return fitted.join('')+'...';
}

function roundedBox(ctx,x,y,width,height,radius) {
  ctx.beginPath();
  ctx.moveTo(x+radius,y);
  ctx.lineTo(x+width-radius,y);
  ctx.quadraticCurveTo(x+width,y,x+width,y+radius);
  ctx.lineTo(x+width,y+height-radius);
  ctx.quadraticCurveTo(x+width,y+height,x+width-radius,y+height);
  ctx.lineTo(x+radius,y+height);
  ctx.quadraticCurveTo(x,y+height,x,y+height-radius);
  ctx.lineTo(x,y+radius);
  ctx.quadraticCurveTo(x,y,x+radius,y);
  ctx.closePath();
}

export async function createPoster(data,preferredCover,themeColor) {
  const [qr,cover,logo,avatar] = await Promise.all([
    QRCode.toCanvas(data.url,{scale:1,margin:1,errorCorrectionLevel:'M'}),
    loadImage(preferredCover || data.cover).then(image=>image || (preferredCover && preferredCover!==data.cover ? loadImage(data.cover) : null)),
    loadImage(data.logo),loadImage(data.avatar),
  ]);
  const canvas = document.createElement('canvas');
  const ctx = canvas.getContext('2d');
  if (!ctx) throw new Error('Canvas unavailable');
  const font = "'Roboto', sans-serif";
  const width = 850, pad = 48, content = width-2*pad;
  const coverHeight = cover ? 400 : 128;
  const headerHeight = cover ? 88 : coverHeight;
  const titleY = coverHeight+pad;
  ctx.font = '700 48px '+font;
  const title = lines(ctx,data.title,content);
  const descriptionY = titleY+title.length*60+20;
  ctx.font = '28px '+font;
  const description = lines(ctx,data.description,content-32).slice(0,6);
  const descriptionHeight = description.length ? description.length*50 : 16;
  const footerY = descriptionY+descriptionHeight+32;
  const qrInnerSize = Math.max(112,qr.width*2);
  const qrSide = qrInnerSize+16, qrX = width-pad-qrSide;
  const height = footerY+qrSide+68;
  canvas.width = width;
  canvas.height = height;
  ctx.fillStyle = '#fff';
  ctx.fillRect(0,0,width,height);
  ctx.save();
  ctx.fillStyle = themeColor;
  ctx.globalAlpha = .1;
  ctx.beginPath();
  ctx.arc(width-50,50,150,0,2*Math.PI);
  ctx.fill();
  ctx.beginPath();
  ctx.arc(20,height-20,100,0,2*Math.PI);
  ctx.fill();
  if (!cover) {
    ctx.globalAlpha = .2;
    ctx.fillRect(0,0,width,headerHeight);
  }
  ctx.restore();
  if (cover) crop(ctx,cover,0,0,width,coverHeight);
  ctx.fillStyle = 'rgb(255 255 255 / .76)';
  ctx.fillRect(0,0,width,headerHeight);
  ctx.textBaseline = 'middle';
  ctx.textAlign = 'right';
  ctx.font = '22px '+font;
  ctx.fillStyle = 'rgb(31 41 55 / .68)';
  const dateWidth = ctx.measureText(data.date).width;
  if (data.date) ctx.fillText(data.date,width-pad,headerHeight/2);
  ctx.textAlign = 'left';
  ctx.font = '700 32px '+font;
  ctx.fillStyle = '#1f2937';
  const logoScale = logo ? 44/Math.max(logo.naturalWidth,logo.naturalHeight) : 0;
  const logoWidth = logo ? logo.naturalWidth*logoScale+16 : 0;
  const brand = fitText(ctx,data.site,content-logoWidth-(dateWidth ? dateWidth+32 : 0));
  if (logo) {
    const {actualBoundingBoxAscent:ascent,actualBoundingBoxDescent:descent} = ctx.measureText(brand);
    const offset = Number.isFinite(ascent) && Number.isFinite(descent) ? (descent-ascent)/2 : 0;
    const w = logo.naturalWidth*logoScale, h = logo.naturalHeight*logoScale;
    ctx.drawImage(logo,pad,(headerHeight-h)/2+offset,w,h);
  }
  ctx.fillText(brand,pad+logoWidth,headerHeight/2);
  ctx.textBaseline = 'top';
  ctx.font = '700 48px '+font;
  ctx.fillStyle = '#111827';
  title.forEach((line,index)=>ctx.fillText(line,pad,titleY+index*60));
  if (description.length) {
    ctx.fillStyle = '#e5e7eb';
    roundedBox(ctx,pad,descriptionY-16,8,descriptionHeight+16,4);
    ctx.fill();
    ctx.fillStyle = '#4b5563';
    ctx.font = '28px '+font;
    description.forEach((line,index)=>ctx.fillText(line,pad+32,descriptionY+index*50));
  }
  ctx.beginPath();
  ctx.strokeStyle = '#f3f4f6';
  ctx.lineWidth = 2;
  ctx.moveTo(pad,footerY-16);
  ctx.lineTo(width-pad,footerY-16);
  ctx.stroke();
  const avatarY = footerY+16, avatarSize = 128;
  if (avatar) {
    ctx.beginPath();
    ctx.arc(pad+64,avatarY+64,64,0,Math.PI*2);
    ctx.closePath();
    ctx.save();
    ctx.clip();
    crop(ctx,avatar,pad,avatarY,avatarSize,avatarSize);
    ctx.restore();
    ctx.strokeStyle = '#fff';
    ctx.lineWidth = 4;
    ctx.stroke();
  }
  const authorX = pad+(avatar ? avatarSize+32 : 0);
  ctx.font = '24px '+font;
  ctx.fillStyle = '#9ca3af';
  ctx.fillText(data.authorLabel,authorX,avatarY+24);
  ctx.font = '700 40px '+font;
  ctx.fillStyle = '#1f2937';
  ctx.fillText(fitText(ctx,data.author,qrX-48-authorX),authorX,avatarY+72);
  ctx.save();
  ctx.fillStyle = '#fff';
  ctx.shadowColor = 'rgb(0 0 0 / .05)';
  ctx.shadowBlur = 8;
  ctx.shadowOffsetY = 4;
  roundedBox(ctx,qrX,footerY,qrSide,qrSide,8);
  ctx.fill();
  ctx.restore();
  ctx.imageSmoothingEnabled = false;
  ctx.drawImage(qr,qrX+8,footerY+8,qrInnerSize,qrInnerSize);
  ctx.textAlign = 'center';
  ctx.fillStyle = '#9ca3af';
  ctx.font = '20px '+font;
  ctx.fillText(fitText(ctx,data.scanLabel,qrSide),qrX+qrSide/2,footerY+qrSide+12);
  return new Promise((resolve,reject)=>canvas.toBlob(blob=>blob ? resolve(blob) : reject(new Error('PNG export failed')),'image/png'));
}

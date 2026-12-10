(() => {
  if (window.AppPdfExport) return;
  const base = document.currentScript?.src || new URL((window.APP_BASE_PATH || '') + '/assets/js/pdf-export.js', location.href).href;
  let dependencies, running = false;
  const clean = text => String(text || '').replace(/\r/g, '').replace(/[\x00-\x08\x0b\x0c\x0e-\x1f]/g, '').trim();
  async function load() {
    if (!dependencies) dependencies = (async () => {
      if (!window.jspdf?.jsPDF) await new Promise((resolve, reject) => {
        const script = document.createElement('script'); script.src = new URL('vendor/jspdf.umd.min.js?v=4.2.1', base).href;
        script.onload = resolve; script.onerror = () => reject(new Error('PDF-Modul konnte nicht geladen werden.'));
        document.head.appendChild(script);
      });
      const fonts = await Promise.all(['Regular','Bold'].map(async style => {
        const response = await fetch(new URL(`../fonts/Roboto-${style}.ttf?v=1`, base));
        if (!response.ok) throw new Error('PDF-Schrift konnte nicht geladen werden.');
        const bytes = new Uint8Array(await response.arrayBuffer()); let binary = '';
        for (let i=0;i<bytes.length;i+=8192) binary += String.fromCharCode(...bytes.subarray(i,i+8192));
        return btoa(binary);
      }));
      return fonts;
    })().catch(error => {dependencies = null; throw error;});
    return dependencies;
  }
  function read(root) {
    if (!root) throw new Error('Keine Druckdaten vorhanden. Bitte die Ansicht aktualisieren.');
    return {
      title: clean(root.querySelector('.print-title-wrap p')?.textContent || document.querySelector('h1')?.textContent || 'Stromplan'),
      company: clean(document.querySelector('.corporate-name')?.textContent),
      accent: getComputedStyle(document.documentElement).getPropertyValue('--brand-primary').trim(),
      logo: root.querySelector('.print-logo') ? (root.dataset.pdfLogo || root.querySelector('.print-logo').src) : null,
      qr: root.querySelector('img[data-share-qr]')?.getAttribute('src'),
      circuits: [...root.querySelectorAll('.circuit-visual')].map(circuit => ({
        title: clean(circuit.querySelector('h2')?.textContent),
        phases: [...circuit.querySelectorAll('.phase-visual')].map(phase => ({
          name: clean(phase.querySelector('h3')?.textContent),
          amps: clean(phase.querySelector('.phase-value')?.textContent),
          quantity: clean(phase.querySelector('.phase-visual-header span')?.textContent),
          info: clean([...phase.querySelector('.phase-visual-header').children].find(el => el.tagName === 'DIV' && !el.classList.contains('d-flex') && !el.classList.contains('progress'))?.textContent),
          percent: Math.min(100, Math.max(0, parseFloat(phase.querySelector('.progress-bar')?.style.width) || 0)),
          state: phase.classList.contains('phase-visual-danger') ? 'danger' : phase.classList.contains('phase-visual-warning') ? 'warning' : 'normal',
          items: [...phase.querySelectorAll('.phase-visual-item')].map(item => ({
            name: clean(item.querySelector('strong')?.textContent), info: clean(item.querySelector('.small-muted')?.textContent), remarks: clean(item.querySelector('.plan-remarks')?.textContent)
          }))
        }))
      })),
      headers: [...root.querySelectorAll('.print-table thead th')].map(cell => clean(cell.textContent)),
      rows: [...root.querySelectorAll('.print-table tbody tr')].map(row => [...row.cells].map(cell => clean(cell.textContent)))
    };
  }
  async function rasterLogo(url) {
    if (!url) return null;
    try {
      const controller = new AbortController(); const timer = setTimeout(()=>controller.abort(),4000);
      let blob;
      try {const response=await fetch(url,{signal:controller.signal,credentials:'same-origin',referrerPolicy:'no-referrer'});if(!response.ok)return null;blob=await response.blob();}
      finally {clearTimeout(timer);}
      const object = URL.createObjectURL(blob);
      try {
        const image = new Image(); image.src=object; await image.decode();
        const canvas=document.createElement('canvas');const ratio=Math.min(1,800/Math.max(image.width,image.height));
        canvas.width=Math.max(1,Math.round(image.width*ratio));canvas.height=Math.max(1,Math.round(image.height*ratio));
        canvas.getContext('2d').drawImage(image,0,0,canvas.width,canvas.height);
        return {data:canvas.toDataURL('image/png'),width:image.width,height:image.height};
      } finally {URL.revokeObjectURL(object);}
    } catch {return null;}
  }
  async function create(root) {
    // Capture one consistent DOM snapshot before awaiting assets or later live updates.
    const data=read(root); const fonts=await load();
    const doc=new window.jspdf.jsPDF({unit:'mm',format:'a4',compress:true,putOnlyUsedFonts:true});
    fonts.forEach((font,index)=>{const file=`Roboto-${index?'Bold':'Regular'}.ttf`;doc.addFileToVFS(file,font);doc.addFont(file,'Roboto',index?'bold':'normal');});
    doc.setProperties({title:'Stromplan - '+data.title,subject:'Stromplanung',creator:'Stromplaner'});
    const margin=12, right=198, bottom=285, width=186, gap=4, column=(width-gap*2)/3;
    const color=/^#[a-f0-9]{6}$/i.test(data.accent)?data.accent:'#0d6efd';
    const ink=[30,38,46], muted=[80,90,100], border=[208,216,224], accent=[1,3,5].map(i=>parseInt(color.slice(i,i+2),16));
    const font=(size=9,bold=false,color=ink)=>{doc.setFont('Roboto',bold?'bold':'normal');doc.setFontSize(size);doc.setTextColor(...color);};
    const lines=(value,max,size=9,bold=false)=>{font(size,bold);return doc.splitTextToSize(clean(value),max);};
    const draw=(text,x,y,size=9,bold=false,color=ink)=>{font(size,bold,color);doc.text(text,x,y,{lineHeightFactor:1.2});};
    const header=()=>{draw('Stromplan Übersicht',margin,18,16,true);const title=lines(data.title,width,10);draw(title,margin,24,10);return 27+title.length*4;};
    let y=header();
    if(data.company){const company=lines(data.company,width-40,8);draw(company,margin,y,8,false,muted);y+=company.length*3.5+2;}
    const logo=await rasterLogo(data.logo);
    if(logo){const w=Math.min(30,logo.width/logo.height*12),h=w*logo.height/logo.width;doc.addImage(logo.data,'PNG',right-w,12,w,h);}
    if(data.qr?.startsWith('data:image/')){const qr=await rasterLogo(data.qr);if(qr){doc.addImage(qr.data,'PNG',right-18,y,18,18);y+=20;}}
    y+=3;
    for(const circuit of data.circuits){
      let first=true; const states=circuit.phases.map(phase=>({phase,index:0,carry:null}));
      do {
        if(y>bottom-55){doc.addPage();y=header();}
        const title=lines(circuit.title+(first?'':' · Fortsetzung'),width,11,true);draw(title,margin,y,11,true);y+=title.length*4.5+3;
        const top=y, contentTop=top+27; let end=contentTop;
        states.forEach((state,index)=>{
          const phase=state.phase,x=margin+index*(column+gap);
          const status=phase.state==='danger'?[200,45,55]:phase.state==='warning'?[185,120,0]:accent;
          doc.setFillColor(241,244,247);doc.setDrawColor(...border);doc.roundedRect(x,top,column,24,2,2,'FD');
          draw(phase.name,x+3,top+6,10,true);draw(phase.amps,x+3,top+13,13,true);font(7,false,muted);doc.text(phase.quantity,x+column-3,top+6,{align:'right'});
          draw(lines(phase.info,column-6,7),x+3,top+18,7,false,muted);
          doc.setFillColor(218,225,232);doc.roundedRect(x+3,top+21,column-6,1.4,.6,.6,'F');doc.setFillColor(...status);if(phase.percent)doc.roundedRect(x+3,top+21,(column-6)*phase.percent/100,1.4,Math.min(.6,(column-6)*phase.percent/200),.6,'F');
          let cy=contentTop;
          if(!phase.items.length) {draw('Keine Geräte',x+3,cy+5,8,false,muted);cy+=10;}
          while(state.index<phase.items.length||state.carry){
            if(!state.carry){const item=phase.items[state.index++];state.carry=[...lines(item.name,column-6,8.5,true).map(text=>({text,bold:true})),...lines(item.info,column-6,7).map(text=>({text,bold:false})),...(item.remarks?lines(item.remarks,column-6,7.5).map(text=>({text,bold:false})):[])];}
            const available=Math.floor((bottom-cy-5)/3.7);if(available<2)break;
            const part=state.carry.splice(0,available),h=part.length*3.7+5;
            doc.setDrawColor(...border);doc.setFillColor(255,255,255);doc.roundedRect(x,cy,column,h,1.5,1.5,'FD');
            part.forEach((line,i)=>draw(line.text,x+3,cy+4+i*3.7,line.bold?8.5:7.5,line.bold,line.bold?ink:muted));
            cy+=h+2;if(!state.carry.length)state.carry=null;else break;
          }
          end=Math.max(end,cy);
        });
        first=false;y=end+7;
        if(states.some(state=>state.index<state.phase.items.length||state.carry)){doc.addPage();y=header();}
      } while(states.some(state=>state.index<state.phase.items.length||state.carry));
    }
    if(!data.circuits.length)draw('Keine Stromkreise vorhanden.',margin,y,10);
    // The device list always starts on a fresh page, independent of graphic length.
    doc.addPage();y=header();
    draw('Geräteliste',margin,y,12,true);y+=6;
    const ratios=[.18,.10,.06,.12,.06,.10,.09,.08,.21], widths=data.headers.map((_,i)=>width*(ratios[i]||1/data.headers.length));
    const tableHeader=()=>{let x=margin;const cells=data.headers.map((value,i)=>lines(value,widths[i]-3,7,true));const h=Math.max(1,...cells.map(c=>c.length))*3.2+4;cells.forEach((text,i)=>{doc.setFillColor(238,242,246);doc.setDrawColor(...border);doc.rect(x,y,widths[i],h,'FD');draw(text,x+1.5,y+3.5,7,true);x+=widths[i];});y+=h;};
    tableHeader();
    for(const row of data.rows){
      let cells=data.headers.map((_,i)=>lines(row[i]||'',widths[i]-3,7));
      do{
        if(y>bottom-8){doc.addPage();y=header();draw('Geräteliste · Fortsetzung',margin,y,12,true);y+=6;tableHeader();}
        const available=Math.max(1,Math.floor((bottom-y-3)/3.2)),count=Math.min(available,Math.max(...cells.map(c=>c.length))),h=count*3.2+3;
        let x=margin;cells.forEach((cell,i)=>{doc.setDrawColor(...border);doc.rect(x,y,widths[i],h);const text=cell.splice(0,count);if(text.length)draw(text,x+1.5,y+3.3,7);x+=widths[i];});y+=h;
        if(cells.some(c=>c.length)){doc.addPage();y=header();draw('Geräteliste · Fortsetzung',margin,y,12,true);y+=6;tableHeader();}
      }while(cells.some(c=>c.length));
    }
    return {doc, filename:'Stromplan - '+data.title.replace(/[<>:"/\\|?*\x00-\x1f]/g,'-').slice(0,120)+'.pdf', logoMissing:Boolean(data.logo&&!logo)};
  }
  window.AppPdfExport={get busy(){return running;},create,async download(root){if(running)return;running=true;try{const result=await create(root);result.doc.save(result.filename);if(result.logoMissing&&window.AppUI)AppUI.info('PDF erstellt. Das externe Firmenlogo konnte nicht eingebettet werden.');}finally{running=false;}}};
})();

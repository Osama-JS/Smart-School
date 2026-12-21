import{r as d,j as e}from"./app-BnTnM2cS.js";import{Q as xe}from"./index-DZpXMZkr.js";import{P as Q}from"./printer-DKiIqal4.js";import{X as ce}from"./x-BS7EnGiZ.js";import{S as pe}from"./sparkles-DVirZ35M.js";import{S as W}from"./shield-check-DU7gvNy_.js";import{T as G}from"./triangle-alert-DgPorK_3.js";import{R as be}from"./refresh-cw-De5Y0VEh.js";import{K}from"./key-round-BGYzpPF2.js";import{E as I}from"./eye-BMI3XL_O.js";import{E as X}from"./eye-off-UobK_5zW.js";import{G as me}from"./graduation-cap-Ml3k1Ggw.js";import{Q as fe}from"./qr-code-CNuncl0y.js";import{F as ge}from"./file-text-PcYNQ0Ce.js";import{U as he}from"./user-XaQSYr9K.js";import{C as E}from"./check-tT4XraO9.js";import{C as q}from"./copy-D1OSehoA.js";import{L as ue}from"./lock-Rj4l8uiv.js";import{D as ke}from"./download-BH4Ysi8r.js";import{M as ve}from"./message-circle-a1IB-eN3.js";/* empty css            */import"./index-C1N271aA.js";import"./createLucideIcon-DuBd2bVb.js";function i(a){return a==null?"":String(a).replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#039;")}function we(a){if(!a)return"";let t=String(a).replace(/\D+/g,"");return t.startsWith("00")&&(t=t.slice(2)),/^05\d{8}$/.test(t)&&(t="966"+t.slice(1)),t.length>=8?t:""}function Ge({isOpen:a,credentials:t,logoUrl:N,reportDesign:T,isQuickResetting:g=!1,onClose:b,onOpenResetPassword:A,onQuickResetPassword:Y,onDownloadSinglePdf:J}){const[n,$]=d.useState(!0),[h,V]=d.useState(!0),[m,Z]=d.useState(!0),[u,O]=d.useState(!0),[z,P]=d.useState("a4"),[f,k]=d.useState(null),[L,C]=d.useState(""),F=d.useRef(null);if(d.useEffect(()=>{a&&($(!0),k(null),C(""))},[a,t?.student_id,t?.password,t?.issued_at]),d.useEffect(()=>(document.body.style.overflow=a?"hidden":"",()=>{document.body.style.overflow=""}),[a]),d.useEffect(()=>{if(!a)return;const s=x=>{x.key==="Escape"&&b()};return window.addEventListener("keydown",s),()=>window.removeEventListener("keydown",s)},[a,b]),!a||!t)return null;const v=T?.school_name||"مدارس القيم الأهلية",M=T?.default_brand_color||"#5b8a2d",c=/^#[0-9a-fA-F]{3,8}$/.test(M)?M:"#5b8a2d",w=typeof window<"u"?`${window.location.origin}/login`:"/login",l=!!t.password,ee=l?n?t.password:"••••••••":"غير محفوظة",j=we(t.phone),y=t.section_name&&t.section_name!=="غير محدد"?t.section_name:"",p=[t.grade_name&&t.grade_name!=="غير محدد"?t.grade_name:null,t.division_name&&t.division_name!=="غير محدد"?t.division_name:null].filter(Boolean).join(" / "),S=async(s,x)=>{if(s)try{if(navigator.clipboard&&typeof navigator.clipboard.writeText=="function")await navigator.clipboard.writeText(s);else{const o=document.createElement("textarea");o.value=s,o.style.position="fixed",o.style.opacity="0",document.body.appendChild(o),o.select(),document.execCommand("copy"),document.body.removeChild(o)}k(x),setTimeout(()=>{k(o=>o===x?null:o)},2e3)}catch{k(null)}},R=()=>{const s=[`السلام عليكم، بيانات دخول الطالب: ${t.name||"الطالب"}`,`إلى بوابة ${v}:`,`رابط الدخول: ${w}`,`اسم المستخدم: ${t.username||""}`];return l&&n&&s.push(`كلمة المرور: ${t.password}`),p&&s.push(`الصف والشعبة: ${p}`),t.must_change_password&&s.push("ملاحظة: سيُطلب تغيير كلمة المرور عند أول تسجيل دخول."),s.join(`
`)},te=()=>{if(!j)return;const s=`https://wa.me/${j}?text=${encodeURIComponent(R())}`;window.open(s,"_blank","noopener,noreferrer")},re=()=>{C("");const s=window.open("","_blank","width=920,height=780");if(!s){C("المتصفح منع فتح نافذة الطباعة. يرجى السماح بالنوافذ المنبثقة لهذا الموقع ثم المحاولة مجدداً.");return}const x=i(t.name||"طالب"),o=i(t.username||""),U=i(v),_=i(y),D=i(p),ae=i(w),B=i(N||""),oe=new Date().toLocaleDateString("ar-SA",{year:"numeric",month:"long",day:"numeric"}),de=i(oe),le=l?n?`<span class="pwd-plain">${i(t.password)}</span>`:'<span class="pwd-masked">••••••••</span>':'<span class="pwd-empty">غير محفوظة</span>',H=m&&F.current?.querySelector("svg")?.outerHTML||"",r=z==="a5",ie=B?`<img src="${B}" class="logo" alt="${U}" />`:'<svg class="logo-svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" /></svg>',ne=l?t.must_change_password?"ملاحظة أمنية: سيُطلب من الطالب تعيين كلمة مرور جديدة عند أول تسجيل دخول.":"الرجاء الاحتفاظ بهذه الوثيقة في مكان آمن وعدم مشاركة بيانات الدخول مع أي شخص غير الوالدين.":"كلمة المرور غير متاحة للعرض لأنها غير محفوظة. يمكنك توليد كلمة مرور جديدة من المودل قبل الطباعة.";s.document.write(`<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8" />
    <title>بطاقة بيانات دخول الطالب - ${x}</title>
    <style>
        @page {
            size: ${r?"A5 portrait":"A4 portrait"};
            margin: ${r?"8mm":"12mm"};
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Tajawal', 'Segoe UI', Tahoma, Arial, sans-serif;
            background: #f1f5f9;
            margin: 0;
            padding: ${r?"16px":"28px"};
            display: flex;
            justify-content: center;
            align-items: flex-start;
            color: #0f172a;
        }
        .card {
            width: 100%;
            max-width: ${r?"520px":"720px"};
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.08);
        }
        .header {
            background: ${c};
            color: #ffffff;
            padding: ${r?"18px 20px 26px":"26px 28px 34px"};
            text-align: center;
            position: relative;
        }
        .header::after {
            content: '';
            position: absolute;
            bottom: -14px;
            left: 0;
            right: 0;
            height: 28px;
            background: #ffffff;
            border-radius: 50% 50% 0 0 / 100% 100% 0 0;
        }
        .logo-wrap {
            width: ${r?"56px":"68px"};
            height: ${r?"56px":"68px"};
            margin: 0 auto 10px;
            background: #ffffff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 10px rgba(0,0,0,0.12);
            position: relative;
            z-index: 1;
        }
        .logo {
            width: ${r?"38px":"46px"};
            height: ${r?"38px":"46px"};
            object-fit: contain;
        }
        .logo-svg {
            width: 34px;
            height: 34px;
            color: ${c};
        }
        .school-name {
            margin: 0;
            font-size: ${r?"17px":"20px"};
            font-weight: 800;
            position: relative;
            z-index: 1;
        }
        .doc-title {
            margin: 8px 0 2px;
            font-size: ${r?"18px":"22px"};
            font-weight: 900;
            position: relative;
            z-index: 1;
        }
        .doc-subtitle {
            margin: 0;
            font-size: 12px;
            opacity: 0.92;
            position: relative;
            z-index: 1;
        }
        .body {
            padding: ${r?"14px 20px 20px":"20px 28px 26px"};
        }
        .student-box {
            text-align: center;
            margin-bottom: ${r?"14px":"18px"};
        }
        .student-label {
            font-size: 12px;
            color: #64748b;
            font-weight: 700;
        }
        .student-name {
            margin: 4px 0;
            font-size: ${r?"19px":"22px"};
            font-weight: 900;
            color: #0f172a;
        }
        .meta-row {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 8px;
            margin-top: 6px;
        }
        .meta-tag {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            color: #334155;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
        }
        .cred-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 14px;
        }
        .cred-item {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-right: 5px solid ${c};
            border-radius: 12px;
            padding: ${r?"10px 12px":"14px 16px"};
            text-align: center;
        }
        .cred-item.pwd {
            border-right-color: #0f172a;
        }
        .cred-label {
            font-size: 12px;
            color: #64748b;
            font-weight: 700;
            margin-bottom: 6px;
        }
        .cred-val {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: ${r?"16px":"19px"};
            font-weight: 900;
            direction: ltr;
            background: #ffffff;
            border: 1px dashed #94a3b8;
            border-radius: 8px;
            padding: 7px 10px;
            word-break: break-all;
            color: #0f172a;
        }
        .pwd-masked { color: #64748b; letter-spacing: 3px; }
        .pwd-empty { color: #b45309; font-family: 'Tajawal', Arial, sans-serif; font-size: 13px; }
        .qr-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 10px 14px;
            margin-bottom: 14px;
        }
        .qr-box {
            background: #ffffff;
            padding: 6px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .qr-box svg {
            width: ${r?"60px":"72px"};
            height: ${r?"60px":"72px"};
        }
        .qr-info {
            flex: 1;
            min-width: 0;
        }
        .qr-title {
            font-size: 12px;
            font-weight: 800;
            color: #1e293b;
            margin-bottom: 4px;
        }
        .qr-url {
            font-family: ui-monospace, monospace;
            font-size: 11px;
            color: #475569;
            direction: ltr;
            text-align: right;
            word-break: break-all;
        }
        .note-box {
            background: #fffbeb;
            border: 1px solid #fde68a;
            color: #92400e;
            border-radius: 10px;
            padding: 8px 12px;
            font-size: 11px;
            font-weight: 700;
            text-align: center;
            margin-bottom: 14px;
        }
        .sig-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            border-top: 2px dashed #e2e8f0;
            padding-top: 12px;
            margin-top: 10px;
        }
        .sig-cell {
            text-align: center;
            font-size: 11px;
            color: #475569;
            font-weight: 700;
        }
        .sig-line {
            margin-top: 22px;
            border-bottom: 1px dotted #94a3b8;
        }
        .footer {
            margin-top: 12px;
            display: flex;
            justify-content: space-between;
            font-size: 10px;
            color: #64748b;
            font-weight: 600;
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .card {
                box-shadow: none;
                max-width: 100%;
                border: 1px solid #cbd5e1;
            }
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="header">
            <div class="logo-wrap">${ie}</div>
            <h1 class="school-name">${U}</h1>
            <div class="doc-title">بطاقة بيانات دخول الطالب</div>
            <p class="doc-subtitle">وثيقة تسليم بيانات الدخول إلى البوابة التعليمية</p>
        </div>
        <div class="body">
            <div class="student-box">
                <div class="student-label">الطالب / الطالبة</div>
                <h2 class="student-name">${x}</h2>
                ${h&&(_||D)?`
                    <div class="meta-row">
                        ${_?`<span class="meta-tag">القسم: ${_}</span>`:""}
                        ${D?`<span class="meta-tag">الصف والشعبة: ${D}</span>`:""}
                    </div>
                `:""}
            </div>

            <div class="cred-grid">
                <div class="cred-item">
                    <div class="cred-label">اسم المستخدم</div>
                    <div class="cred-val">${o}</div>
                </div>
                <div class="cred-item pwd">
                    <div class="cred-label">كلمة المرور</div>
                    <div class="cred-val">${le}</div>
                </div>
            </div>

            ${m?`
                <div class="qr-row">
                    <div class="qr-info">
                        <div class="qr-title">رابط الدخول السريع لبوابة الطالب</div>
                        <div class="qr-url">${ae}</div>
                    </div>
                    ${H?`<div class="qr-box">${H}</div>`:""}
                </div>
            `:""}

            <div class="note-box">${i(ne)}</div>

            ${u?`
                <div class="sig-row">
                    <div class="sig-cell">اسم ولي الأمر / المستلم<div class="sig-line"></div></div>
                    <div class="sig-cell">التوقيع بالاستلام<div class="sig-line"></div></div>
                    <div class="sig-cell">تاريخ التسليم<div class="sig-line"></div></div>
                </div>
            `:""}

            <div class="footer">
                <span>تاريخ الإصدار: ${de}</span>
                <span>شؤون الطلاب — سري وخاص</span>
            </div>
        </div>
    </div>
    <script>
        window.onload = function() {
            setTimeout(function() {
                window.focus();
                window.print();
            }, 350);
        };
        window.onafterprint = function() {
            window.close();
        };
    <\/script>
</body>
</html>`),s.document.close()},se=new Date().toLocaleDateString("ar-SA",{year:"numeric",month:"long",day:"numeric"});return e.jsxs("div",{className:"fixed inset-0 z-50 flex items-center justify-center p-4",dir:"rtl",children:[e.jsx("div",{className:"absolute inset-0 bg-slate-900/50 backdrop-blur-md animate-fade-in",onClick:b}),e.jsxs("div",{className:"relative bg-white dark:bg-slate-900 rounded-3xl shadow-2xl w-full max-w-3xl z-10 overflow-hidden border border-slate-200/80 dark:border-slate-800 animate-scale-in",children:[e.jsxs("div",{className:"flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/80",children:[e.jsxs("div",{className:"flex items-center gap-3",children:[e.jsx("div",{className:"w-10 h-10 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center border border-indigo-200/70 dark:border-indigo-500/20",children:e.jsx(Q,{size:19})}),e.jsxs("div",{children:[e.jsx("h3",{className:"text-base sm:text-lg font-black text-slate-800 dark:text-white",children:"بطاقة بيانات دخول الطالب والطباعة"}),e.jsx("p",{className:"text-xs font-medium text-slate-500 dark:text-slate-400",children:"معاينة حية لبيانات الطالب مع خيارات الطباعة والنسخ والمشاركة وتصدير PDF"})]})]}),e.jsx("button",{type:"button",onClick:b,className:"p-2 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors",children:e.jsx(ce,{size:18})})]}),e.jsxs("div",{className:"p-5 sm:p-6 max-h-[78vh] overflow-y-auto space-y-4",children:[t.action==="create"&&e.jsx("div",{className:"flex items-center justify-between gap-3 p-3.5 rounded-2xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/20 text-emerald-800 dark:text-emerald-300 text-xs font-bold",children:e.jsxs("div",{className:"flex items-center gap-2",children:[e.jsx(pe,{size:16,className:"shrink-0"}),e.jsx("span",{children:"تم إنشاء حساب الطالب بنجاح — البيانات جاهزة للطباعة أو المشاركة."})]})}),t.action==="reset"&&e.jsxs("div",{className:"flex flex-wrap items-center justify-between gap-2 p-3.5 rounded-2xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/20 text-emerald-800 dark:text-emerald-300 text-xs font-bold",children:[e.jsxs("div",{className:"flex items-center gap-2",children:[e.jsx(W,{size:16,className:"shrink-0"}),e.jsx("span",{children:"تم إعادة تعيين كلمة المرور بنجاح — كلمة المرور الجديدة ظاهرة وجاهزة للتسليم."})]}),t.revoked_tokens&&e.jsx("span",{className:"px-2.5 py-0.5 rounded-lg bg-white/80 dark:bg-slate-800 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-700 text-[11px]",children:"تم إنهاء الجلسات النشطة"})]}),!l&&t.student_id&&e.jsxs("div",{className:"p-4 rounded-2xl bg-amber-50/90 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 space-y-3",children:[e.jsxs("div",{className:"flex items-start gap-2.5 text-amber-800 dark:text-amber-300 text-xs font-bold leading-relaxed",children:[e.jsx(G,{size:17,className:"shrink-0 mt-0.5"}),e.jsx("div",{children:"كلمة المرور الحالية لهذا الطالب غير مخزنة للعرض. يمكنك توليد كلمة مرور سهلة فوراً لتظهر في البطاقة وتُطبع معه:"})]}),e.jsxs("div",{className:"flex flex-wrap items-center gap-2",children:[e.jsxs("button",{type:"button",disabled:g,onClick:()=>Y?.(t.student_id),className:"inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition-colors disabled:opacity-50",children:[e.jsx(be,{size:14,className:g?"animate-spin":""}),e.jsx("span",{children:g?"جاري التوليد...":"توليد كلمة مرور سريعة الآن"})]}),e.jsxs("button",{type:"button",disabled:g,onClick:()=>A?.(t.student_id),className:"inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white dark:bg-slate-800 border border-amber-300 dark:border-amber-700 text-amber-800 dark:text-amber-300 hover:bg-amber-100/60 dark:hover:bg-slate-700 text-xs font-bold transition-colors",children:[e.jsx(K,{size:14}),e.jsx("span",{children:"تعيين كلمة مرور مخصصة"})]})]})]}),L&&e.jsxs("div",{className:"p-3 rounded-2xl bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/20 text-rose-700 dark:text-rose-300 text-xs font-bold flex items-center gap-2",children:[e.jsx(G,{size:15,className:"shrink-0"}),e.jsx("span",{children:L})]}),e.jsxs("div",{className:"flex flex-wrap items-center justify-between gap-2 p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/70 dark:border-slate-800",children:[e.jsxs("div",{className:"flex flex-wrap items-center gap-1.5",children:[l&&e.jsxs("button",{type:"button",onClick:()=>$(!n),className:`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border transition-colors ${n?"bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30":"bg-white text-slate-500 border-slate-200 dark:bg-slate-900 dark:text-slate-400 dark:border-slate-700"}`,children:[n?e.jsx(I,{size:13}):e.jsx(X,{size:13}),e.jsx("span",{children:"إظهار كلمة المرور"})]}),e.jsxs("button",{type:"button",onClick:()=>V(!h),className:`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border transition-colors ${h?"bg-primary-50 text-primary-700 border-primary-200 dark:bg-primary-500/15 dark:text-primary-300 dark:border-primary-500/30":"bg-white text-slate-500 border-slate-200 dark:bg-slate-900 dark:text-slate-400 dark:border-slate-700"}`,children:[e.jsx(me,{size:13}),e.jsx("span",{children:"الصف والشعبة"})]}),e.jsxs("button",{type:"button",onClick:()=>Z(!m),className:`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border transition-colors ${m?"bg-primary-50 text-primary-700 border-primary-200 dark:bg-primary-500/15 dark:text-primary-300 dark:border-primary-500/30":"bg-white text-slate-500 border-slate-200 dark:bg-slate-900 dark:text-slate-400 dark:border-slate-700"}`,children:[e.jsx(fe,{size:13}),e.jsx("span",{children:"رمز QR والرابط"})]}),e.jsxs("button",{type:"button",onClick:()=>O(!u),className:`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border transition-colors ${u?"bg-primary-50 text-primary-700 border-primary-200 dark:bg-primary-500/15 dark:text-primary-300 dark:border-primary-500/30":"bg-white text-slate-500 border-slate-200 dark:bg-slate-900 dark:text-slate-400 dark:border-slate-700"}`,children:[e.jsx(ge,{size:13}),e.jsx("span",{children:"توقيع الاستلام"})]})]}),e.jsxs("div",{className:"inline-flex items-center p-1 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700",children:[e.jsx("button",{type:"button",onClick:()=>P("a4"),className:`px-2.5 py-1 rounded-lg text-[11px] font-bold transition-colors ${z==="a4"?"bg-slate-800 text-white dark:bg-slate-700":"text-slate-500 dark:text-slate-400 hover:text-slate-700"}`,children:"بطاقة A4"}),e.jsx("button",{type:"button",onClick:()=>P("a5"),className:`px-2.5 py-1 rounded-lg text-[11px] font-bold transition-colors ${z==="a5"?"bg-slate-800 text-white dark:bg-slate-700":"text-slate-500 dark:text-slate-400 hover:text-slate-700"}`,children:"مدمجة A5"})]})]}),e.jsxs("div",{className:"rounded-3xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 overflow-hidden shadow-sm",children:[e.jsxs("div",{className:"px-6 pt-6 pb-8 text-center text-white relative",style:{backgroundColor:c},children:[e.jsx("div",{className:"w-16 h-16 mx-auto mb-2.5 rounded-full bg-white shadow-md flex items-center justify-center p-2",children:N?e.jsx("img",{src:N,alt:v,className:"w-11 h-11 object-contain"}):e.jsx(W,{size:30,style:{color:c}})}),e.jsx("h4",{className:"text-base font-extrabold",children:v}),e.jsx("div",{className:"text-lg font-black mt-2",children:"بطاقة بيانات دخول الطالب"}),e.jsx("p",{className:"text-xs opacity-90",children:"وثيقة تسليم بيانات الدخول إلى البوابة التعليمية"}),e.jsx("div",{className:"absolute -bottom-3 left-0 right-0 h-6 bg-white dark:bg-slate-950 rounded-t-[100%]"})]}),e.jsxs("div",{className:"px-5 sm:px-7 pb-6 pt-3 space-y-4",children:[e.jsxs("div",{className:"text-center",children:[e.jsx("div",{className:"text-xs font-bold text-slate-400",children:"الطالب / الطالبة"}),e.jsx("div",{className:"text-xl font-black text-slate-800 dark:text-white mt-0.5",children:t.name}),h&&(y||p)&&e.jsxs("div",{className:"flex flex-wrap justify-center gap-2 mt-2",children:[y&&e.jsxs("span",{className:"px-3 py-1 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold border border-slate-200/70 dark:border-slate-700",children:["القسم: ",y]}),p&&e.jsxs("span",{className:"px-3 py-1 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold border border-slate-200/70 dark:border-slate-700",children:["الصف والشعبة: ",p]})]})]}),e.jsxs("div",{className:"grid grid-cols-1 sm:grid-cols-2 gap-3",children:[e.jsxs("div",{className:"rounded-2xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 border-r-4 p-4",style:{borderRightColor:c},children:[e.jsxs("div",{className:"flex items-center justify-between mb-2",children:[e.jsxs("span",{className:"text-xs font-bold text-slate-500 dark:text-slate-400 flex items-center gap-1.5",children:[e.jsx(he,{size:14})," اسم المستخدم"]}),e.jsx("button",{type:"button",onClick:()=>S(t.username,"username"),className:"p-1.5 rounded-lg hover:bg-white dark:hover:bg-slate-800 text-slate-400 hover:text-primary-600 transition-colors",title:"نسخ اسم المستخدم",children:f==="username"?e.jsx(E,{size:14,className:"text-emerald-500"}):e.jsx(q,{size:14})})]}),e.jsx("div",{className:"bg-white dark:bg-slate-950 border border-dashed border-slate-300 dark:border-slate-700 rounded-xl py-2.5 px-3 text-center font-mono text-lg font-black text-slate-800 dark:text-white tracking-wide break-all",dir:"ltr",children:t.username})]}),e.jsxs("div",{className:"rounded-2xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 border-r-4 border-r-slate-800 dark:border-r-emerald-500 p-4",children:[e.jsxs("div",{className:"flex items-center justify-between mb-2",children:[e.jsxs("span",{className:"text-xs font-bold text-slate-500 dark:text-slate-400 flex items-center gap-1.5",children:[e.jsx(ue,{size:14})," كلمة المرور"]}),e.jsx("div",{className:"flex items-center gap-1",children:l&&e.jsxs(e.Fragment,{children:[e.jsx("button",{type:"button",onClick:()=>$(!n),className:"p-1.5 rounded-lg hover:bg-white dark:hover:bg-slate-800 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 transition-colors",title:n?"إخفاء":"إظهار",children:n?e.jsx(X,{size:14}):e.jsx(I,{size:14})}),e.jsx("button",{type:"button",onClick:()=>S(t.password,"password"),className:"p-1.5 rounded-lg hover:bg-white dark:hover:bg-slate-800 text-slate-400 hover:text-primary-600 transition-colors",title:"نسخ كلمة المرور",children:f==="password"?e.jsx(E,{size:14,className:"text-emerald-500"}):e.jsx(q,{size:14})})]})})]}),e.jsx("div",{className:`bg-white dark:bg-slate-950 border border-dashed border-slate-300 dark:border-slate-700 rounded-xl py-2.5 px-3 text-center font-mono text-lg font-black tracking-wide break-all ${l?"text-emerald-700 dark:text-emerald-400":"text-amber-600 dark:text-amber-400 font-sans text-sm"}`,dir:l?"ltr":"rtl",children:ee})]})]}),m&&e.jsxs("div",{className:"flex items-center justify-between gap-4 p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800",children:[e.jsxs("div",{className:"min-w-0 flex-1",children:[e.jsx("div",{className:"text-xs font-bold text-slate-700 dark:text-slate-200",children:"رابط الدخول السريع لبوابة الطالب"}),e.jsx("div",{className:"text-xs font-mono text-slate-500 dark:text-slate-400 mt-1 break-all text-right",dir:"ltr",children:w}),e.jsx("div",{className:"text-[11px] text-slate-400 dark:text-slate-500 mt-1",children:"امسح الرمز بكاميرا الجوال للانتقال المباشر إلى صفحة تسجيل الدخول"})]}),e.jsx("div",{ref:F,className:"p-2 bg-white rounded-xl border border-slate-200 shrink-0",children:e.jsx(xe,{value:w,size:76})})]}),t.must_change_password&&e.jsx("div",{className:"px-4 py-2.5 rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20 text-amber-800 dark:text-amber-300 text-xs font-bold text-center",children:"ملاحظة: سيُطلب من الطالب تعيين كلمة مرور جديدة عند أول تسجيل دخول"}),u&&e.jsxs("div",{className:"grid grid-cols-3 gap-3 pt-3 border-t border-dashed border-slate-200 dark:border-slate-800 text-center text-[11px] font-bold text-slate-500 dark:text-slate-400",children:[e.jsxs("div",{children:[e.jsx("div",{children:"اسم ولي الأمر / المستلم"}),e.jsx("div",{className:"mt-5 border-b border-dotted border-slate-300 dark:border-slate-700"})]}),e.jsxs("div",{children:[e.jsx("div",{children:"التوقيع بالاستلام"}),e.jsx("div",{className:"mt-5 border-b border-dotted border-slate-300 dark:border-slate-700"})]}),e.jsxs("div",{children:[e.jsx("div",{children:"تاريخ التسليم"}),e.jsx("div",{className:"mt-5 border-b border-dotted border-slate-300 dark:border-slate-700"})]})]}),e.jsxs("div",{className:"flex items-center justify-between text-[11px] text-slate-400 dark:text-slate-500 pt-1",children:[e.jsxs("span",{children:["تاريخ الإصدار: ",se]}),e.jsx("span",{children:"شؤون الطلاب — سري وخاص"})]})]})]})]}),e.jsxs("div",{className:"flex flex-wrap items-center justify-between gap-2.5 px-6 py-4 border-t border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/80",children:[e.jsxs("div",{className:"flex flex-wrap items-center gap-2",children:[e.jsxs("button",{type:"button",onClick:re,className:"inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-gradient-to-r from-primary-600 to-primary-500 hover:from-primary-700 hover:to-primary-600 text-white text-xs sm:text-sm font-bold shadow-md shadow-primary-500/20 transition-all",children:[e.jsx(Q,{size:16}),e.jsx("span",{children:"طباعة البطاقة الرسمية"})]}),t.student_id&&e.jsxs("button",{type:"button",onClick:()=>J?.(t.student_id),className:"inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl text-xs sm:text-sm font-bold border bg-rose-50 dark:bg-rose-500/10 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-500/25 hover:bg-rose-100 dark:hover:bg-rose-500/20 transition-colors",children:[e.jsx(ke,{size:15}),e.jsx("span",{children:"تحميل البطاقة PDF"})]}),e.jsxs("button",{type:"button",onClick:()=>S(R(),"all"),className:`inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl text-xs sm:text-sm font-bold border transition-all ${f==="all"?"bg-emerald-50 text-emerald-700 border-emerald-300 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30":"bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700"}`,children:[f==="all"?e.jsx(E,{size:15}):e.jsx(q,{size:15}),e.jsx("span",{children:f==="all"?"تم النسخ ✓":"نسخ بيانات الدخول"})]}),e.jsxs("button",{type:"button",disabled:!j,onClick:te,title:j?`إرسال إلى ${t.phone}`:"لا يوجد رقم هاتف مسجل",className:"inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl text-xs sm:text-sm font-bold border bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/25 hover:bg-emerald-100 dark:hover:bg-emerald-500/20 transition-colors disabled:opacity-40 disabled:cursor-not-allowed",children:[e.jsx(ve,{size:15}),e.jsx("span",{children:"إرسال عبر واتساب"})]})]}),e.jsxs("div",{className:"flex items-center gap-2",children:[l&&t.student_id&&e.jsxs("button",{type:"button",onClick:()=>A?.(t.student_id),className:"inline-flex items-center gap-1.5 px-4 py-2.5 rounded-2xl text-xs font-bold text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors",children:[e.jsx(K,{size:14}),e.jsx("span",{children:"تغيير كلمة المرور"})]}),e.jsx("button",{type:"button",onClick:b,className:"px-4 py-2.5 rounded-2xl text-xs sm:text-sm font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200/70 dark:hover:bg-slate-700 transition-colors",children:"إغلاق"})]})]})]})]})}export{Ge as default};

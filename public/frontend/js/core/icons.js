// Local, dependency-free outline icons; consistent 24x24 geometry.
const shapes = {
 dashboard:['M3 3h8v8H3z M13 3h8v5h-8z M3 13h8v8H3z M13 10h8v11h-8z'],
 calendar:['M3 5h18v16H3z M7 3v4 M17 3v4 M3 10h18 M8 14h2 M14 14h2 M8 18h2'],
 chart:['M3 3v18h18 M7 17v-6 M12 17V7 M17 17V4'],
 folder:['M3 7h7l2 2h9v11H3z M3 7V4h7l2 3 M8 13h8 M8 16h6'],
 users:['M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2 M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7 M21 21v-2a4 4 0 0 0-3-4 M16 4a3.5 3.5 0 0 1 0 7'],
 award:['M12 15a6 6 0 1 0 0-12 6 6 0 0 0 0 12 M8 14l-2 7 6-3 6 3-2-7'],
 wallet:['M20 7V5H4v15h16v-5 M4 5l13-2 M15 9h7v6h-7z M18 12h.1'],
 clipboard:['M9 4H5v17h14V4h-4 M9 2h6v5H9z M8 14l3 3 5-6'],
 bell:['M18 8a6 6 0 0 0-12 0c0 7-3 8-3 9h18c0-1-3-2-3-9 M10 21h4'],
 mail:['M3 5h18v14H3z M3 6l9 7 9-7'],
 shield:['M12 3l8 3v6c0 5-8 9-8 9s-8-4-8-9V6z M9 12l2 2 4-4'],
 building:['M4 21h16 M7 21V3h10v18 M10 7h1 M13 7h1 M10 11h1 M13 11h1 M10 15h4'],
 logs:['M5 3h14v18H5z M8 8h8 M8 12h8 M8 16h5'],
 user:['M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M4 21v-2a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v2'],
 logout:['M10 4H4v16h6 M13 8l4 4-4 4 M8 12h12'],
 menu:['M4 6h16 M4 12h16 M4 18h16'],
 search:['M10.5 17a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13 M16 16l4 4'],
 plus:['M12 5v14 M5 12h14'],
 arrow:['M6 18L18 6 M9 6h9v9'],
 refresh:['M20 7V3 M20 7h-4 M20 7a8 8 0 1 0 0 10'],
 chevronLeft:['M15 5l-7 7 7 7'],chevronRight:['M9 5l7 7-7 7'],today:['M4 5h16v16H4z M8 3v4 M16 3v4 M4 10h16 M9 14h6v4H9z']
};
export function icon(name){
 const ns='http://www.w3.org/2000/svg', svg=document.createElementNS(ns,'svg');
 for(const [k,v] of Object.entries({viewBox:'0 0 24 24',fill:'none',stroke:'currentColor','stroke-width':'1.7','stroke-linecap':'round','stroke-linejoin':'round','aria-hidden':'true',class:'shell-icon',focusable:'false'})) svg.setAttribute(k,v);
 for(const d of shapes[name]||shapes.logs){const path=document.createElementNS(ns,'path');path.setAttribute('d',d);svg.append(path);}
 return svg;
}

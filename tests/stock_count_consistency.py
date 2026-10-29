import subprocess,json,os
from pathlib import Path
root=Path(__file__).resolve().parent.parent
php=os.environ.get('PHP_BINARY','php')
def endpoint(action,category=''):
 result=subprocess.run([php,str(root/'tests/stock_count_endpoint.php'),action,category],cwd=root,capture_output=True,text=True,check=True)
 return json.loads(result.stdout)
live=endpoint('live_stock_overview')
assert live['success']
for category,count in live['categories'].items():
 detail=endpoint('get_stock_in_category_details',category)
 assert detail['status']=='success',(category,detail.get('message'))
 assert all(r['status_badge']=='In Stock' for r in detail['records']),category
 assert count==detail['total_in_stock'],(category,count,detail['total_in_stock'])
 print(f'{category}: card={count}, popup={detail["total_in_stock"]} PASS')
assert sum(p['live_stock'] for p in live['products'])==live['total_available']
print('PASS: live cards match popup counts for every category; product totals agree.')

// src/components/HelpAssistant.jsx
//
// The "?" button in the header (or F1): a drawer with help for the page you are on — the guide's articles about
// it, opened in place — plus a search over the whole guide and a link to the Help Center. Only articles this user
// may read are offered (utils/helpSearch.visibleArticles).

import { useEffect, useMemo, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { Button, Collapse, Divider, Drawer, Empty, Flex, Input, List, Tooltip, Typography } from 'antd';
import { BookOutlined, CheckCircleOutlined, ExportOutlined, QuestionCircleOutlined } from '@ant-design/icons';
import useAuth from '../hooks/useAuth';
import { articlesForPath, articleById, richText, searchArticles, visibleArticles } from '../utils/helpSearch';
import { COLORS } from '../utils/theme';

const START = ['how-it-works', 'navigation', 'walkthrough', 'errors'];

// one article, read inside the drawer
const ArticleBody = ({ article, onOpenPage }) => (
  <div>
    <Typography.Paragraph type="secondary">{article.summary}</Typography.Paragraph>
    {article.steps?.length > 0 && (
      <ol style={{ paddingLeft: 20, marginTop: 0 }}>
        {article.steps.map((s, i) => (
          <li key={i} style={{ marginBottom: 6 }}>
            {typeof s === 'object' ? <><Link to={`/help/${s.to}`}><strong>{s.title}</strong></Link> {richText(s.text ?? '')}</> : richText(s)}
          </li>
        ))}
      </ol>
    )}
    {article.sections?.length > 0 && (
      <ol style={{ paddingLeft: 20, marginTop: 0 }}>
        {article.sections.map((sec) => <li key={sec.title} style={{ marginBottom: 6 }}>{sec.title}</li>)}
      </ol>
    )}
    {article.expected?.length > 0 && (
      <Flex vertical gap={6} style={{ marginBottom: 12 }}>
        {article.expected.map((t, i) => (
          <Flex key={i} gap={8} align="baseline"><CheckCircleOutlined style={{ color: COLORS.accent }} /><Typography.Text>{richText(t)}</Typography.Text></Flex>
        ))}
      </Flex>
    )}
    <Flex gap={12} wrap>
      <Link to={`/help/${article.id}`}>Read the full article</Link>
      {article.path && <Typography.Link onClick={() => onOpenPage(article.path)}>Open the page <ExportOutlined /></Typography.Link>}
    </Flex>
  </div>
);

const HelpAssistant = () => {
  const { pathname } = useLocation();
  // open while on the page it was opened on: following a link inside the drawer closes it
  const [openOn, setOpenOn] = useState(null);
  const open = openOn === pathname;
  const setOpen = (value) => setOpenOn(value ? pathname : null);
  const [query, setQuery] = useState('');
  const navigate = useNavigate();
  const { can } = useAuth();
  const articles = useMemo(() => visibleArticles(can), [can]);
  const here = useMemo(() => articlesForPath(articles, pathname), [articles, pathname]);
  const results = useMemo(() => searchArticles(articles, query), [articles, query]);
  const starters = START.map(articleById).filter((a) => a && articles.includes(a));

  // F1 opens help, as in most desktop business software
  useEffect(() => {
    const onKeyDown = (e) => {
      if (e.key === 'F1') {
        e.preventDefault();
        setOpenOn(pathname);
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [pathname]);

  const openPage = (path) => { setOpen(false); navigate(path); };

  return (
    <>
      <Tooltip title="Help (F1)">
        <Button type="text" shape="circle" icon={<QuestionCircleOutlined />} onClick={() => setOpen(true)} aria-label="Help" />
      </Tooltip>
      <Drawer title={<Flex align="center" gap={8}><BookOutlined />Help</Flex>} open={open} onClose={() => setOpen(false)}
        size={460} keyboard={false}
        extra={<Link to="/help">Help Center</Link>}>
        <Input.Search allowClear placeholder="Search the user guide" value={query} onChange={(e) => setQuery(e.target.value)} />

        {query ? (
          <List style={{ marginTop: 12 }} dataSource={results.slice(0, 12)}
            locale={{ emptyText: <Empty description="Nothing found. Try other words." /> }}
            renderItem={(a) => (
              <List.Item><List.Item.Meta title={<Link to={`/help/${a.id}`}>{a.title}</Link>} description={a.summary} /></List.Item>
            )} />
        ) : (
          <>
            <Divider titlePlacement="start">On this page</Divider>
            {here.length ? (
              <Collapse defaultActiveKey={[here[0].id]} items={here.map((a) => ({
                key: a.id, label: a.title, children: <ArticleBody article={a} onOpenPage={openPage} />,
              }))} />
            ) : (
              <Typography.Text type="secondary">There is no guide article for this page yet. Search above, or start with one of these.</Typography.Text>
            )}
            <Divider titlePlacement="start">Start here</Divider>
            <Flex vertical gap={6}>
              {starters.map((a) => <Link key={a.id} to={`/help/${a.id}`}>{a.title}</Link>)}
            </Flex>
          </>
        )}
      </Drawer>
    </>
  );
};

export default HelpAssistant;
